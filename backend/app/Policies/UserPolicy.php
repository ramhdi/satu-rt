<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Account management (spec §3). The superuser manages everyone; the head manages secretary and
 * treasurer accounts only; nobody manages their own account here (own password: ChangePassword).
 * Inactive actors are denied everything.
 */
class UserPolicy
{
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return $user->role->isAdministrative();
    }

    public function view(User $user, User $target): bool
    {
        return $user->is($target) || $this->manages($user, $target);
    }

    /**
     * Creating an account of the given role. Without a role (a "may this person open the create form"
     * check, as the web panel asks) any administrative role may; the role is checked when saving.
     */
    public function create(User $user, ?UserRole $role = null): bool
    {
        return $role === null ? $user->role->isAdministrative() : $this->mayAssign($user, $role);
    }

    /** Edit profile fields, deactivate/reactivate, reset the password. */
    public function update(User $user, User $target): bool
    {
        return $this->manages($user, $target);
    }

    /** Change the role of an account to $role. */
    public function assignRole(User $user, User $target, UserRole $role): bool
    {
        return $this->manages($user, $target) && $this->mayAssign($user, $role);
    }

    public function deactivate(User $user, User $target): bool
    {
        return $this->manages($user, $target);
    }

    public function resetPassword(User $user, User $target): bool
    {
        return $this->manages($user, $target);
    }

    /** List or revoke the devices of an account: an administrative role for its own (lost phone), else whoever manages the account (spec §3). */
    public function manageDevices(User $user, User $target): bool
    {
        return $user->is($target) ? $user->role->isAdministrative() : $this->manages($user, $target);
    }

    public function delete(User $user, User $target): bool
    {
        return false; // accounts are deactivated, never deleted
    }

    private function manages(User $user, User $target): bool
    {
        if ($user->is($target)) {
            return false;
        }

        return match ($user->role) {
            UserRole::Superuser => true,
            UserRole::Head => $target->role->isHeadManageable(),
            default => false,
        };
    }

    private function mayAssign(User $user, UserRole $role): bool
    {
        return match ($user->role) {
            UserRole::Superuser => true,
            UserRole::Head => $role->isHeadManageable(),
            default => false,
        };
    }
}
