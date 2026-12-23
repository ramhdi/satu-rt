<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rules that must hold across all account changes (spec §3). Call inside a transaction.
 * Violations are ValidationExceptions so the API answers 422 and the CLI can print them.
 */
final class UserInvariants
{
    /** The last active superuser can be neither deactivated nor demoted. */
    public static function assertNotLastActiveSuperuser(User $user, string $field): void
    {
        if (! $user->is_active || $user->role !== UserRole::Superuser) {
            return;
        }

        // Lock the other superusers (FOR UPDATE cannot be combined with count()) so two requests
        // cannot demote each other at the same time and leave none.
        $others = User::query()
            ->where('role', UserRole::Superuser->value)
            ->where('is_active', true)
            ->whereKeyNot($user->getKey())
            ->lockForUpdate()
            ->pluck('id');

        if ($others->isEmpty()) {
            throw ValidationException::withMessages([$field => 'Admin Sistem aktif terakhir tidak boleh dinonaktifkan atau diturunkan perannya.']);
        }
    }

    /** At most one active head; moving the role is done with TransferHead. */
    public static function assertNoOtherActiveHead(?User $except, string $field): void
    {
        $exists = User::query()
            ->where('role', UserRole::Head->value)
            ->where('is_active', true)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->getKey()))
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([$field => 'Sudah ada Ketua RT aktif. Gunakan pengalihan jabatan Ketua RT.']);
        }
    }

    /** Cut off everything the user is logged in with: device tokens, web sessions, remember token. */
    public static function revokeAccess(User $user): void
    {
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->getKey())->delete();
        $user->forceFill(['remember_token' => null])->save();
    }
}
