<?php

namespace App\Policies;

use App\Models\User;

/** @see RecordPolicy */
class PersonPolicy extends RecordPolicy
{
    /** Merging two persons (NIK corrections, duplicates) is for head and superuser. */
    public function merge(User $user): bool
    {
        return $user->role->isAdministrative();
    }
}
