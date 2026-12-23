<?php

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/** Log in through the real endpoint and return the bearer token. */
function apiToken(User $user, string $device = 'Test phone', string $password = 'password'): string
{
    return test()->postJson('/api/v1/auth/login', [
        'username' => $user->username, 'password' => $password, 'device_name' => $device,
    ])->assertOk()->json('token');
}

/** A request builder that carries exactly this token (and forgets any cached guard user). */
function api(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($token);
}

function anon(): TestCase
{
    app('auth')->forgetGuards();

    return test()->flushHeaders();
}

describe('login', function () {
    it('returns a device token, the user and a 90 day expiry', function () {
        $user = User::factory()->head()->create(['username' => 'ketua']);

        $response = $this->postJson('/api/v1/auth/login', ['username' => 'ketua', 'password' => 'password', 'device_name' => 'Samsung A15'])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.username', 'ketua')
            ->assertJsonPath('user.role', 'head')
            ->assertJsonMissingPath('user.password');

        $token = PersonalAccessToken::findToken($response->json('token'));

        expect($token->name)->toBe('Samsung A15')
            ->and($token->expires_at->isSameDay(now()->addDays(90)))->toBeTrue()
            ->and($user->fresh()->last_login_at)->not->toBeNull();
    });

    it('accepts any capitalisation of the username', function () {
        User::factory()->create(['username' => 'siti']);

        $this->postJson('/api/v1/auth/login', ['username' => ' SITI ', 'password' => 'password', 'device_name' => 'x'])->assertOk();
    });

    it('gives the same answer for a wrong password, an unknown user and a deactivated user', function () {
        User::factory()->create(['username' => 'aktif']);
        User::factory()->inactive()->create(['username' => 'nonaktif']);

        $messages = collect([
            ['aktif', 'salah-salah'],
            ['tidak.ada', 'password'],
            ['nonaktif', 'password'],
        ])->map(fn (array $c) => $this->postJson('/api/v1/auth/login', ['username' => $c[0], 'password' => $c[1], 'device_name' => 'x'])
            ->assertUnprocessable()
            ->json('errors.username.0'));

        expect($messages->unique()->all())->toBe(['Nama pengguna atau kata sandi salah.']);
    });

    it('requires username, password and device name', function () {
        $this->postJson('/api/v1/auth/login', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'password', 'device_name']);
    });

    it('limits attempts to 5 per minute per username and address, even for the right password', function () {
        User::factory()->create(['username' => 'budi']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/v1/auth/login', ['username' => 'budi', 'password' => 'wrong-'.$attempt, 'device_name' => 'x'])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['username' => 'budi', 'password' => 'password', 'device_name' => 'x'])
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'too_many_requests')
            ->assertHeader('Retry-After');

        // Another username from the same address is not blocked by that bucket.
        User::factory()->create(['username' => 'siti']);
        $this->postJson('/api/v1/auth/login', ['username' => 'siti', 'password' => 'password', 'device_name' => 'x'])->assertOk();
    });
});

describe('token lifecycle', function () {
    it('answers 401 with a stable code without a token or with a bad one', function () {
        anon()->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        api('1|not-a-real-token')->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    });

    it('slides the expiry while the device is used and expires it after 90 idle days', function () {
        $user = User::factory()->create();
        $token = apiToken($user);

        $this->travel(60)->days();
        api($token)->getJson('/api/v1/auth/me')->assertOk();

        // Used 60 days in, so it now lasts until day 150, not day 90.
        $this->travel(80)->days(); // day 140
        api($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(91)->days(); // idle for 91 days
        api($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    });

    it('rewrites the expiry at most about once an hour', function () {
        $token = apiToken(User::factory()->create());
        $row = PersonalAccessToken::findToken($token);
        $first = $row->expires_at->copy();

        $this->travel(10)->minutes();
        api($token)->getJson('/api/v1/auth/me')->assertOk();

        expect($row->fresh()->expires_at->eq($first))->toBeTrue();

        $this->travel(2)->hours();
        api($token)->getJson('/api/v1/auth/me')->assertOk();
        expect($row->fresh()->expires_at->gt($first))->toBeTrue();
    });

    it('logs out the calling device only', function () {
        $user = User::factory()->create();
        $phone = apiToken($user, 'Phone');
        $tablet = apiToken($user, 'Tablet');

        api($phone)->postJson('/api/v1/auth/logout')->assertNoContent();

        api($phone)->getJson('/api/v1/auth/me')->assertUnauthorized();
        api($tablet)->getJson('/api/v1/auth/me')->assertOk();
    });

    it('rejects a deactivated user at once, even if a token somehow survived', function () {
        $user = User::factory()->create();
        $token = apiToken($user);
        $user->forceFill(['is_active' => false])->save(); // bypasses DeactivateUser, so the token is still there

        api($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        expect($user->tokens()->count())->toBe(0);
    });

    it('returns the current user', function () {
        $user = User::factory()->treasurer()->create(['name' => 'Bu Bendahara']);

        api(apiToken($user))->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Bu Bendahara')
            ->assertJsonPath('data.role', 'treasurer');
    });
});

describe('forced password change', function () {
    it('blocks everything except me, change-password and logout until the password is changed', function () {
        $user = User::factory()->head()->mustChangePassword()->create();
        $token = apiToken($user);

        api($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.must_change_password', true);

        foreach (['/api/v1/users', '/api/v1/devices', '/api/v1/user-directory'] as $path) {
            api($token)->getJson($path)->assertForbidden()->assertJsonPath('code', 'password_change_required');
        }

        api($token)->postJson('/api/v1/auth/change-password', ['current_password' => 'password', 'password' => 'kata-sandi-baru'])->assertNoContent();

        api($token)->getJson('/api/v1/users')->assertOk();
        api($token)->getJson('/api/v1/auth/me')->assertJsonPath('data.must_change_password', false);
    });

    it('keeps this device logged in and revokes the others', function () {
        $user = User::factory()->create();
        $phone = apiToken($user, 'Phone');
        $tablet = apiToken($user, 'Tablet');

        api($phone)->postJson('/api/v1/auth/change-password', ['current_password' => 'password', 'password' => 'kata-sandi-baru'])->assertNoContent();

        api($phone)->getJson('/api/v1/auth/me')->assertOk();
        api($tablet)->getJson('/api/v1/auth/me')->assertUnauthorized();
        apiToken($user, 'Phone', 'kata-sandi-baru');
    });

    it('rejects a wrong current password, an unchanged one and a short one', function (array $payload, string $field) {
        $token = apiToken(User::factory()->create());

        api($token)->postJson('/api/v1/auth/change-password', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'wrong current' => [['current_password' => 'nope-nope', 'password' => 'kata-sandi-baru'], 'current_password'],
        'unchanged' => [['current_password' => 'password', 'password' => 'password'], 'password'],
        'short' => [['current_password' => 'password', 'password' => 'short'], 'password'],
        'missing' => [[], 'current_password'],
    ]);
});
