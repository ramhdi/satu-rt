<?php

use App\Actions\Users\ChangePassword;
use App\Actions\Users\CreateUser;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ResetPassword;
use App\Actions\Users\TransferHead;
use App\Actions\Users\UpdateUser;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

function newUserData(array $overrides = []): array
{
    return array_merge(['name' => 'Siti Aminah', 'username' => 'siti', 'password' => 'rahasia123', 'role' => 'secretary'], $overrides);
}

describe('CreateUser', function () {
    it('creates an active account with a hashed password that must be changed', function () {
        $user = (new CreateUser)->execute(newUserData());

        expect($user->username)->toBe('siti')
            ->and($user->role)->toBe(UserRole::Secretary)
            ->and($user->is_active)->toBeTrue()
            ->and($user->must_change_password)->toBeTrue()
            ->and(Hash::check('rahasia123', $user->password))->toBeTrue()
            ->and($user->password)->not->toBe('rahasia123');
    });

    it('treats usernames case-insensitively and keeps a deactivated one reserved', function () {
        $first = (new CreateUser)->execute(newUserData(['username' => 'Siti']));
        expect($first->username)->toBe('siti');

        expect(fn () => (new CreateUser)->execute(newUserData(['username' => 'SITI'])))->toThrow(ValidationException::class);

        (new DeactivateUser)->execute($first);
        expect(fn () => (new CreateUser)->execute(newUserData(['username' => 'siti'])))->toThrow(ValidationException::class);
    });

    it('validates the fields', function (array $overrides, string $errorKey) {
        try {
            (new CreateUser)->execute(newUserData($overrides));
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey($errorKey);

            return;
        }

        throw new RuntimeException('Expected a validation error.');
    })->with([
        'short password' => [['password' => 'short'], 'password'],
        'bad username' => [['username' => 'Has Space'], 'username'],
        'short username' => [['username' => 'ab'], 'username'],
        'unknown role' => [['role' => 'admin'], 'role'],
        'missing name' => [['name' => ''], 'name'],
        'bad email' => [['email' => 'nope'], 'email'],
    ]);

    it('allows only one active head', function () {
        (new CreateUser)->execute(newUserData(['username' => 'ketua1', 'role' => 'head']));

        expect(fn () => (new CreateUser)->execute(newUserData(['username' => 'ketua2', 'role' => 'head'])))
            ->toThrow(ValidationException::class);
    });

    it('allows a new head once the previous one is inactive', function () {
        User::factory()->head()->inactive()->create();

        expect((new CreateUser)->execute(newUserData(['role' => 'head']))->role)->toBe(UserRole::Head);
    });
});

describe('UpdateUser', function () {
    it('edits profile fields and never the username', function () {
        $user = User::factory()->create(['username' => 'budi']);

        (new UpdateUser)->execute($user, ['name' => 'Budi S.', 'phone' => '0812', 'username' => 'other']);

        expect($user->fresh()->name)->toBe('Budi S.')->and($user->fresh()->username)->toBe('budi');
    });

    it('refuses to demote the last active superuser, but allows it when another exists', function () {
        $only = User::factory()->superuser()->create();

        expect(fn () => (new UpdateUser)->execute($only, ['role' => 'secretary']))->toThrow(ValidationException::class);

        User::factory()->superuser()->create();
        (new UpdateUser)->execute($only, ['role' => 'secretary']);
        expect($only->fresh()->role)->toBe(UserRole::Secretary);
    });

    it('refuses to make a second head and points to the transfer', function () {
        User::factory()->head()->create();
        $secretary = User::factory()->create();

        expect(fn () => (new UpdateUser)->execute($secretary, ['role' => 'head']))->toThrow(ValidationException::class);
    });

    it('rejects an email that another account uses', function () {
        User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->create();

        expect(fn () => (new UpdateUser)->execute($user, ['email' => 'taken@example.test']))->toThrow(ValidationException::class);
    });
});

describe('DeactivateUser and ReactivateUser', function () {
    it('cuts off tokens, web sessions and the remember token', function () {
        $user = User::factory()->create();
        $user->createToken('Phone');
        $user->createToken('Tablet');
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        (new DeactivateUser)->execute($user);

        expect($user->fresh()->is_active)->toBeFalse()
            ->and($user->tokens()->count())->toBe(0)
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and($user->fresh()->remember_token)->toBeNull();
    });

    it('is idempotent', function () {
        $user = User::factory()->inactive()->create();

        expect((new DeactivateUser)->execute($user)->is_active)->toBeFalse();
    });

    it('refuses to deactivate the last active superuser', function () {
        $only = User::factory()->superuser()->create();
        User::factory()->superuser()->inactive()->create();

        expect(fn () => (new DeactivateUser)->execute($only))->toThrow(ValidationException::class)
            ->and($only->fresh()->is_active)->toBeTrue();
    });

    it('reactivates, unless that would make two heads', function () {
        $old = User::factory()->head()->inactive()->create();
        (new ReactivateUser)->execute($old);
        expect($old->fresh()->is_active)->toBeTrue();

        $other = User::factory()->head()->inactive()->create();
        expect(fn () => (new ReactivateUser)->execute($other))->toThrow(ValidationException::class);
    });
});

describe('ResetPassword', function () {
    it('sets a temporary password, forces a change and logs the user out everywhere', function () {
        $user = User::factory()->create();
        $user->createToken('Phone');

        $temporary = (new ResetPassword)->execute($user);

        expect(strlen($temporary))->toBeGreaterThanOrEqual(8)
            ->and(Hash::check($temporary, $user->fresh()->password))->toBeTrue()
            ->and($user->fresh()->must_change_password)->toBeTrue()
            ->and($user->tokens()->count())->toBe(0);
    });

    it('accepts a chosen temporary password but not a short one', function () {
        $user = User::factory()->create();

        expect((new ResetPassword)->execute($user, 'sementara1'))->toBe('sementara1');
        expect(fn () => (new ResetPassword)->execute($user, 'short'))->toThrow(ValidationException::class);
    });
});

describe('ChangePassword', function () {
    it('changes the password, clears the forced change and revokes the other devices', function () {
        $user = User::factory()->mustChangePassword()->create(['password' => 'lama12345']);
        $keep = $user->createToken('This phone')->accessToken;
        $user->createToken('Old tablet');

        (new ChangePassword)->execute($user, 'lama12345', 'baru123456', keepTokenId: $keep->id);

        expect(Hash::check('baru123456', $user->fresh()->password))->toBeTrue()
            ->and($user->fresh()->must_change_password)->toBeFalse()
            ->and($user->tokens()->pluck('id')->all())->toBe([$keep->id]);
    });

    it('rejects a wrong current password, the same password and a short one', function (string $current, string $new, string $key) {
        $user = User::factory()->create(['password' => 'lama12345']);

        try {
            (new ChangePassword)->execute($user, $current, $new);
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey($key);

            return;
        }

        throw new RuntimeException('Expected a validation error.');
    })->with([
        'wrong current' => ['salah12345', 'baru123456', 'current_password'],
        'same as current' => ['lama12345', 'lama12345', 'password'],
        'too short' => ['lama12345', 'pendek', 'password'],
    ]);
});

describe('TransferHead', function () {
    it('promotes the new head and turns the old one into a secretary', function () {
        $old = User::factory()->head()->create();
        $new = User::factory()->treasurer()->create();

        (new TransferHead)->execute($new);

        expect($new->fresh()->role)->toBe(UserRole::Head)
            ->and($old->fresh()->role)->toBe(UserRole::Secretary)
            ->and($old->fresh()->is_active)->toBeTrue()
            ->and(User::where('role', 'head')->where('is_active', true)->count())->toBe(1);
    });

    it('can deactivate the outgoing head instead, cutting off their devices', function () {
        $old = User::factory()->head()->create();
        $old->createToken('Phone');
        $new = User::factory()->create();

        (new TransferHead)->execute($new, deactivateOld: true);

        expect($old->fresh()->is_active)->toBeFalse()
            ->and($old->tokens()->count())->toBe(0)
            ->and($new->fresh()->role)->toBe(UserRole::Head);
    });

    it('works when there is no head yet', function () {
        $new = User::factory()->create();

        (new TransferHead)->execute($new);

        expect($new->fresh()->role)->toBe(UserRole::Head);
    });

    it('rejects superusers, inactive users and the current head as the new head', function (Closure $make) {
        $make();
    })->with([
        'superuser' => [fn () => expect(fn () => (new TransferHead)->execute(User::factory()->superuser()->create()))->toThrow(ValidationException::class)],
        'inactive' => [fn () => expect(fn () => (new TransferHead)->execute(User::factory()->inactive()->create()))->toThrow(ValidationException::class)],
        'already head' => [fn () => expect(fn () => (new TransferHead)->execute(User::factory()->head()->create()))->toThrow(ValidationException::class)],
    ]);
});
