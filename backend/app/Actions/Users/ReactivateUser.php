<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReactivateUser
{
    public function execute(User $user): User
    {
        return DB::transaction(function () use ($user): User {
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($user->is_active) {
                return $user;
            }

            if ($user->role === UserRole::Head) {
                UserInvariants::assertNoOtherActiveHead($user, 'is_active');
            }

            $user->forceFill(['is_active' => true])->save();

            return $user;
        });
    }
}
