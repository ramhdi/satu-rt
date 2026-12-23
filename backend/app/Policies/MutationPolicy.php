<?php

namespace App\Policies;

use App\Models\User;

/** @see RecordPolicy */
class MutationPolicy extends RecordPolicy
{
    /** Append-only: never edited or deleted. */
    public function update(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }

    public function restore(User $user): bool
    {
        return false;
    }

    /** A mistake is voided, not edited; only head and superuser may void. */
    public function void(User $user): bool
    {
        return $user->role->isAdministrative();
    }
}
