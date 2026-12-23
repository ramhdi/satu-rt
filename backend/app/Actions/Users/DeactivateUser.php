<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Accounts are never deleted: deactivating cuts off every device and session at once. */
final class DeactivateUser
{
    public function execute(User $user): User
    {
        return DB::transaction(function () use ($user): User {
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $user->is_active) {
                return $user;
            }

            UserInvariants::assertNotLastActiveSuperuser($user, 'is_active');

            $user->forceFill(['is_active' => false])->save();
            UserInvariants::revokeAccess($user);

            return $user;
        });
    }
}
