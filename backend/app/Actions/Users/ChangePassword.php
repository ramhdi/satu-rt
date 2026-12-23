<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** A user changing their own password (also clears a forced change). */
final class ChangePassword
{
    /**
     * @param  int|null  $keepTokenId  the device token making this request, kept logged in; all others are revoked
     */
    public function execute(User $user, string $current, string $new, ?int $keepTokenId = null): void
    {
        Validator::make(['password' => $new], ['password' => ['required', 'string', 'min:8', 'max:72']])->validate();

        if (! Hash::check($current, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini salah.']);
        }

        if (Hash::check($new, $user->password)) {
            throw ValidationException::withMessages(['password' => 'Kata sandi baru harus berbeda dari yang lama.']);
        }

        DB::transaction(function () use ($user, $new, $keepTokenId): void {
            $user->forceFill(['password' => $new, 'must_change_password' => false])->save();
            $revoked = $user->tokens()
                ->when($keepTokenId !== null, fn ($query) => $query->where('id', '!=', $keepTokenId))
                ->delete();

            Audit::record('password_changed', 'user changed own password', $user, ['other_devices_revoked' => $revoked], causer: $user);
        });
    }
}
