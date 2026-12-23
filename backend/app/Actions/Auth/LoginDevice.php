<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

/**
 * Username + password -> a token for one device (spec §10, §11).
 *
 * Every failure gives the same message, so the response does not reveal whether the username
 * exists, is deactivated, or the password was wrong. A hash is always checked, to keep the timing
 * the same for unknown usernames.
 */
final class LoginDevice
{
    /** bcrypt hash of a throwaway string, only used to equalise timing. */
    private const DUMMY_HASH = '$2y$12$tDMSnIQEY2shIIu3q1ZAgOT4q/8TzsTk3zyraxBKvpmsA8xhrqrg.';

    public function execute(string $username, string $password, string $deviceName): NewAccessToken
    {
        $user = User::query()->where('username', strtolower(trim($username)))->first();

        $passwordOk = Hash::check($password, $user->password ?? self::DUMMY_HASH);

        if ($user === null || ! $passwordOk || ! $user->is_active) {
            throw ValidationException::withMessages(['username' => 'Nama pengguna atau kata sandi salah.']);
        }

        return DB::transaction(function () use ($user, $deviceName): NewAccessToken {
            $user->forceFill(['last_login_at' => now()])->save();

            $token = $user->createToken(
                $deviceName,
                ['*'],
                now()->addDays((int) config('satu-rt.token_ttl_days')),
            );

            Audit::record('login', 'user logged in', $user, [
                'via' => 'device',
                'device_name' => $deviceName,
                'device_token_id' => $token->accessToken->getKey(),
            ], causer: $user);

            return $token;
        });
    }
}
