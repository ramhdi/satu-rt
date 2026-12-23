<?php

namespace App\Policies;

use App\Models\User;

/** @see RecordPolicy */
class PersonDocumentPolicy extends RecordPolicy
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
}
