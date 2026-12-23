<?php

namespace App\Policies;

use App\Models\User;

/**
 * Role matrix for records (spec §3). Inactive users are denied everything.
 * Reading is open to every active role; entering data to superuser/head/secretary;
 * deleting (tombstoning) to superuser/head.
 */
abstract class RecordPolicy
{
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->canEnterData();
    }

    public function update(User $user): bool
    {
        return $user->role->canEnterData();
    }

    public function delete(User $user): bool
    {
        return $user->role->isAdministrative();
    }

    public function restore(User $user): bool
    {
        return $user->role->isAdministrative();
    }

    public function forceDelete(User $user): bool
    {
        return false;
    }
}
