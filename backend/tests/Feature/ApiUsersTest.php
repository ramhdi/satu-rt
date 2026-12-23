<?php

use App\Enums\UserRole;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

describe('listing and the directory', function () {
    it('shows the head themselves plus secretaries and treasurers, not the superuser', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $treasurer = User::factory()->treasurer()->create();
        $superuser = User::factory()->superuser()->create();

        $ids = collect(api(apiToken($head))->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('id');

        expect($ids->all())->toContain($head->id, $secretary->id, $treasurer->id)->not->toContain($superuser->id);
    });

    it('shows the superuser everyone, with filters', function () {
        $superuser = User::factory()->superuser()->create();
        User::factory()->head()->create(['name' => 'Pak Ketua']);
        User::factory()->secretary()->inactive()->create(['name' => 'Bu Sekretaris']);

        $token = apiToken($superuser);

        expect(api($token)->getJson('/api/v1/users')->json('data'))->toHaveCount(3)
            ->and(api($token)->getJson('/api/v1/users?role=head')->json('data'))->toHaveCount(1)
            ->and(api($token)->getJson('/api/v1/users?is_active=0')->json('data.0.name'))->toBe('Bu Sekretaris')
            ->and(api($token)->getJson('/api/v1/users?search=ketua')->json('data.0.name'))->toBe('Pak Ketua');
    });

    it('keeps the list closed to secretaries and treasurers', function (string $role) {
        $user = User::factory()->role(UserRole::from($role))->create();

        api(apiToken($user))->getJson('/api/v1/users')->assertForbidden()->assertJsonPath('code', 'forbidden');
    })->with(['secretary', 'treasurer']);

    it('gives every role the minimal directory: id and name, inactive users included', function (string $role) {
        $user = User::factory()->role(UserRole::from($role))->create(['name' => 'Aku']);
        $gone = User::factory()->inactive()->create(['name' => 'Mantan Pengurus']);

        $data = api(apiToken($user))->getJson('/api/v1/user-directory')->assertOk()->json('data');

        expect(collect($data)->firstWhere('id', $gone->id))->toBe(['id' => $gone->id, 'name' => 'Mantan Pengurus'])
            ->and(array_keys($data[0]))->toBe(['id', 'name']);
    })->with(['superuser', 'head', 'secretary', 'treasurer']);
});

describe('creating and updating', function () {
    $payload = fn (array $o = []) => array_merge(['name' => 'Siti Aminah', 'username' => 'siti', 'password' => 'sementara1', 'role' => 'secretary'], $o);

    it('lets the head create a secretary who must change the temporary password', function () use ($payload) {
        $head = User::factory()->head()->create();

        api(apiToken($head))->postJson('/api/v1/users', $payload())
            ->assertCreated()
            ->assertJsonPath('data.username', 'siti')
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonMissingPath('data.password');

        // The new person can log in with the temporary password but is held at the change screen.
        $token = apiToken(User::where('username', 'siti')->first(), password: 'sementara1');
        api($token)->getJson('/api/v1/users')->assertForbidden()->assertJsonPath('code', 'password_change_required');
    });

    it('stops the head creating a head or superuser, and lets the superuser do it', function () use ($payload) {
        $head = User::factory()->head()->inactive()->create();
        $activeHead = User::factory()->head()->create(['username' => 'ketua.aktif']);
        $superuser = User::factory()->superuser()->create();

        foreach (['head', 'superuser'] as $role) {
            api(apiToken($activeHead))->postJson('/api/v1/users', $payload(['username' => "x{$role}", 'role' => $role]))->assertForbidden();
        }

        api(apiToken($superuser))->postJson('/api/v1/users', $payload(['username' => 'it.baru', 'role' => 'superuser']))->assertCreated();
        // A second active head is refused by the rules (use transfer-head), as a 422.
        api(apiToken($superuser))->postJson('/api/v1/users', $payload(['username' => 'ketua.dua', 'role' => 'head']))->assertUnprocessable();
    });

    it('validates the payload', function () use ($payload) {
        $superuser = User::factory()->superuser()->create();
        $token = apiToken($superuser);

        api($token)->postJson('/api/v1/users', $payload(['role' => 'admin']))->assertUnprocessable()->assertJsonValidationErrors('role');
        api($token)->postJson('/api/v1/users', $payload(['password' => 'short']))->assertUnprocessable()->assertJsonValidationErrors('password');
        api($token)->postJson('/api/v1/users', $payload(['username' => $superuser->username]))->assertUnprocessable()->assertJsonValidationErrors('username');
        api($token)->postJson('/api/v1/users', $payload(['username' => 'Bad Name']))->assertUnprocessable()->assertJsonValidationErrors('username');
    });

    it('ignores attempts to set must_change_password, is_active or id through the API', function () use ($payload) {
        $superuser = User::factory()->superuser()->create();

        $id = api(apiToken($superuser))->postJson('/api/v1/users', $payload(['must_change_password' => false, 'is_active' => false, 'id' => 9999]))
            ->assertCreated()->assertJsonPath('data.must_change_password', true)->assertJsonPath('data.is_active', true)->json('data.id');

        expect($id)->not->toBe(9999);
    });

    it('keeps secretaries and treasurers from creating anyone', function () use ($payload) {
        api(apiToken(User::factory()->secretary()->create()))->postJson('/api/v1/users', $payload())->assertForbidden();
    });

    it('lets the head edit a secretary but neither promote them to head nor edit the superuser', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $superuser = User::factory()->superuser()->create();
        $token = apiToken($head);

        api($token)->patchJson("/api/v1/users/{$secretary->id}", ['name' => 'Nama Baru', 'role' => 'treasurer'])
            ->assertOk()->assertJsonPath('data.name', 'Nama Baru')->assertJsonPath('data.role', 'treasurer');
        api($token)->patchJson("/api/v1/users/{$secretary->id}", ['role' => 'head'])->assertForbidden();
        api($token)->patchJson("/api/v1/users/{$superuser->id}", ['name' => 'Diganti'])->assertForbidden();
        api($token)->patchJson("/api/v1/users/{$head->id}", ['name' => 'Diri Sendiri'])->assertForbidden();
    });

    it('lets the superuser change roles, but not demote the last superuser', function () {
        $superuser = User::factory()->superuser()->create();
        $secretary = User::factory()->secretary()->create();
        $token = apiToken($superuser);

        api($token)->patchJson("/api/v1/users/{$secretary->id}", ['role' => 'superuser'])->assertOk();
        // Now there are two, so one may be demoted; the other then is the last.
        api($token)->patchJson("/api/v1/users/{$secretary->id}", ['role' => 'treasurer'])->assertOk();
        // Cannot demote oneself via account management at all (policy), so the last-superuser rule
        // is reached by another superuser:
        $other = User::factory()->superuser()->create();
        api(apiToken($other))->patchJson("/api/v1/users/{$superuser->id}", ['role' => 'treasurer'])->assertOk();
        api(apiToken($other))->patchJson("/api/v1/users/{$other->id}", ['role' => 'treasurer'])->assertForbidden();
    });
});

describe('deactivation, password reset and head transfer', function () {
    it('deactivates a user, logging out their devices at once, and can reactivate', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $secretaryToken = apiToken($secretary);

        api(apiToken($head))->postJson("/api/v1/users/{$secretary->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);

        api($secretaryToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
        anon()->postJson('/api/v1/auth/login', ['username' => $secretary->username, 'password' => 'password', 'device_name' => 'x'])->assertUnprocessable();

        api(apiToken($head))->postJson("/api/v1/users/{$secretary->id}/reactivate")->assertOk()->assertJsonPath('data.is_active', true);
        apiToken($secretary);
    });

    it('never lets anyone deactivate themselves or someone above them', function () {
        $head = User::factory()->head()->create();
        $superuser = User::factory()->superuser()->create();
        $token = apiToken($head);

        api($token)->postJson("/api/v1/users/{$head->id}/deactivate")->assertForbidden();
        api($token)->postJson("/api/v1/users/{$superuser->id}/deactivate")->assertForbidden();
    });

    it('resets a password: temporary one shown once, user logged out, change forced', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $oldToken = apiToken($secretary);

        $response = api(apiToken($head))->postJson("/api/v1/users/{$secretary->id}/reset-password")
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $temporary = $response->json('temporary_password');

        expect(strlen($temporary))->toBeGreaterThanOrEqual(8);
        api($oldToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $newToken = apiToken($secretary, password: $temporary);
        api($newToken)->getJson('/api/v1/auth/me')->assertJsonPath('data.must_change_password', true);
    });

    it('accepts a chosen temporary password and refuses to reset above one\'s level', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $superuser = User::factory()->superuser()->create();
        $token = apiToken($head);

        api($token)->postJson("/api/v1/users/{$secretary->id}/reset-password", ['password' => 'pilihan-saya'])
            ->assertOk()->assertJsonPath('temporary_password', 'pilihan-saya');
        api($token)->postJson("/api/v1/users/{$secretary->id}/reset-password", ['password' => 'x'])->assertUnprocessable();
        api($token)->postJson("/api/v1/users/{$superuser->id}/reset-password")->assertForbidden();
    });

    it('transfers the head role', function () {
        $head = User::factory()->head()->create();
        $treasurer = User::factory()->treasurer()->create();

        api(apiToken($head))->postJson("/api/v1/users/{$treasurer->id}/transfer-head")
            ->assertOk()->assertJsonPath('data.role', 'head');

        expect($head->fresh()->role->value)->toBe('secretary');
    });

    it('can deactivate the outgoing head, who is then logged out', function () {
        $head = User::factory()->head()->create();
        $new = User::factory()->secretary()->create();
        $oldToken = apiToken($head);

        api(apiToken(User::factory()->superuser()->create()))->postJson("/api/v1/users/{$new->id}/transfer-head", ['deactivate_old' => true])->assertOk();

        api($oldToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
    });

    it('refuses a transfer by a secretary and to an ineligible user', function () {
        $secretary = User::factory()->secretary()->create();
        $other = User::factory()->treasurer()->create();
        api(apiToken($secretary))->postJson("/api/v1/users/{$other->id}/transfer-head")->assertForbidden();

        $head = User::factory()->head()->create();
        $superuser = User::factory()->superuser()->create();
        api(apiToken($head))->postJson("/api/v1/users/{$superuser->id}/transfer-head")->assertUnprocessable();
    });
});

describe('devices', function () {
    it('lists the devices the caller may manage, with the current one flagged', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $superuser = User::factory()->superuser()->create();
        apiToken($secretary, 'Redmi Note');
        apiToken($superuser, 'IT Laptop');
        $token = apiToken($head, 'HP Ketua');

        $devices = collect(api($token)->getJson('/api/v1/devices')->assertOk()->json('data'));

        expect($devices->pluck('name')->sort()->values()->all())->toBe(['HP Ketua', 'Redmi Note'])
            ->and($devices->firstWhere('name', 'HP Ketua')['is_current'])->toBeTrue()
            ->and($devices->firstWhere('name', 'Redmi Note')['is_current'])->toBeFalse()
            ->and($devices->firstWhere('name', 'Redmi Note')['user'])->toBe(['id' => $secretary->id, 'name' => $secretary->name]);

        $all = collect(api(apiToken($superuser))->getJson('/api/v1/devices')->json('data'));
        expect($all->pluck('name')->all())->toContain('HP Ketua', 'Redmi Note', 'IT Laptop');
        expect(api(apiToken($superuser))->getJson("/api/v1/devices?user_id={$secretary->id}")->json('data'))->toHaveCount(1);
    });

    it('keeps the device list from secretaries and treasurers', function (string $role) {
        $user = User::factory()->role(UserRole::from($role))->create();

        api(apiToken($user))->getJson('/api/v1/devices')->assertForbidden();
    })->with(['secretary', 'treasurer']);

    it('revokes a device, which then gets 401', function () {
        $head = User::factory()->head()->create();
        $secretary = User::factory()->secretary()->create();
        $phone = apiToken($secretary, 'Lost phone');
        $id = collect(api(apiToken($head))->getJson('/api/v1/devices')->json('data'))->firstWhere('name', 'Lost phone')['id'];

        api(apiToken($head))->deleteJson("/api/v1/devices/{$id}")->assertNoContent();

        api($phone)->getJson('/api/v1/auth/me')->assertUnauthorized();
        api(apiToken($head))->deleteJson("/api/v1/devices/{$id}")->assertNotFound();
    });

    it('refuses to revoke the superuser\'s device by a head, and lets a head revoke their own', function () {
        $head = User::factory()->head()->create();
        $superuser = User::factory()->superuser()->create();
        apiToken($superuser, 'IT Laptop');
        $laptop = PersonalAccessTokenId('IT Laptop');
        $own = apiToken($head, 'Old phone');
        $ownId = PersonalAccessTokenId('Old phone');
        $token = apiToken($head, 'New phone');

        api($token)->deleteJson("/api/v1/devices/{$laptop}")->assertForbidden();
        api($token)->deleteJson("/api/v1/devices/{$ownId}")->assertNoContent();
        api($own)->getJson('/api/v1/auth/me')->assertUnauthorized();
    });
});

function PersonalAccessTokenId(string $name): int
{
    return PersonalAccessToken::where('name', $name)->value('id');
}
