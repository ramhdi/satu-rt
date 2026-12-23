<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Sets a temporary password the person must change at next login, and logs them out everywhere
 * (a reset usually means the old password is forgotten or compromised). There is no email reset.
 */
final class ResetPassword
{
    /** @return string the temporary password, to be handed to the person */
    public function execute(User $user, ?string $temporary = null): string
    {
        $temporary ??= Str::password(12, symbols: false);

        Validator::make(['password' => $temporary], ['password' => ['required', 'string', 'min:8', 'max:72']])->validate();

        DB::transaction(function () use ($user, $temporary): void {
            $user->forceFill(['password' => $temporary, 'must_change_password' => true])->save();
            UserInvariants::revokeAccess($user);

            // The temporary password itself is never logged.
            Audit::record('password_reset', 'password reset to a temporary one', $user);
        });

        return $temporary;
    }
}
