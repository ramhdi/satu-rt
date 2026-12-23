<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

describe('satu-rt:create-superuser', function () {
    it('creates the first account with the password the operator typed', function () {
        $this->artisan('satu-rt:create-superuser', ['username' => 'IT.Guy', '--name' => 'IT Guy'])
            ->expectsQuestion('Kata sandi (min. 8 karakter)', 'rahasia123')
            ->expectsQuestion('Ulangi kata sandi', 'rahasia123')
            ->assertSuccessful();

        $user = User::where('username', 'it.guy')->firstOrFail();

        expect($user->role)->toBe(UserRole::Superuser)
            ->and($user->must_change_password)->toBeFalse()
            ->and(Hash::check('rahasia123', $user->password))->toBeTrue();
    });

    it('refuses mismatching passwords and duplicate usernames', function () {
        $this->artisan('satu-rt:create-superuser', ['username' => 'it.guy', '--name' => 'IT Guy'])
            ->expectsQuestion('Kata sandi (min. 8 karakter)', 'rahasia123')
            ->expectsQuestion('Ulangi kata sandi', 'lain-sekali')
            ->assertFailed();

        expect(User::count())->toBe(0);

        User::factory()->create(['username' => 'it.guy']);
        $this->artisan('satu-rt:create-superuser', ['username' => 'it.guy', '--name' => 'IT Guy'])
            ->expectsQuestion('Kata sandi (min. 8 karakter)', 'rahasia123')
            ->expectsQuestion('Ulangi kata sandi', 'rahasia123')
            ->assertFailed();
    });
});

describe('satu-rt:transfer-head', function () {
    it('hands the role over and reports it', function () {
        $old = User::factory()->head()->create();
        $new = User::factory()->create(['username' => 'bu.sekretaris']);

        $this->artisan('satu-rt:transfer-head', ['username' => 'Bu.Sekretaris'])->assertSuccessful();

        expect($new->fresh()->role)->toBe(UserRole::Head)->and($old->fresh()->role)->toBe(UserRole::Secretary);
    });

    it('deactivates the old head with --deactivate-old', function () {
        $old = User::factory()->head()->create();
        User::factory()->create(['username' => 'pengganti']);

        $this->artisan('satu-rt:transfer-head', ['username' => 'pengganti', '--deactivate-old' => true])->assertSuccessful();

        expect($old->fresh()->is_active)->toBeFalse();
    });

    it('fails for an unknown user or an ineligible one', function () {
        $this->artisan('satu-rt:transfer-head', ['username' => 'nobody'])->assertFailed();

        User::factory()->superuser()->create(['username' => 'it.guy']);
        $this->artisan('satu-rt:transfer-head', ['username' => 'it.guy'])->assertFailed();
    });
});

describe('satu-rt:reset-password', function () {
    it('prints a temporary password once and forces a change', function () {
        $user = User::factory()->create(['username' => 'lupa']);
        $user->createToken('Phone');

        $this->artisan('satu-rt:reset-password', ['username' => 'lupa'])
            ->expectsOutputToContain("Kata sandi sementara untuk 'lupa':")
            ->assertSuccessful();

        expect($user->fresh()->must_change_password)->toBeTrue()->and($user->tokens()->count())->toBe(0);
    });

    it('fails for an unknown user', function () {
        $this->artisan('satu-rt:reset-password', ['username' => 'nobody'])->assertFailed();
    });
});

describe('dev seeder', function () {
    it('creates one account per role, idempotently, in the local environment only', function () {
        config(['satu-rt.seed_fake_data' => false]); // the fake residents have their own test
        $this->seed(DatabaseSeeder::class);
        expect(User::count())->toBe(0); // the test environment is not "local"

        $this->app['env'] = 'local';
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        expect(User::orderBy('username')->pluck('role', 'username')->map->value->all())->toBe([
            'admin' => 'superuser', 'bendahara' => 'treasurer', 'ketua' => 'head', 'sekretaris' => 'secretary',
        ])->and(User::where('username', 'admin')->value('email'))->toBe('admin@satu-rt.test');
    });
});
