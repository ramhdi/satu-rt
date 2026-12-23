<?php

namespace App\Policies;

use App\Models\User;

/** RT identity: everyone reads it (devices sync it), head and superuser edit it. */
class SettingPolicy
{
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function view(User $user): bool
    {
        return true;
    }

    public function update(User $user): bool
    {
        return $user->role->isAdministrative();
    }
}
