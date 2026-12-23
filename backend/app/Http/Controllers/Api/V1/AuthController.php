<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\LoginDevice;
use App\Actions\Users\ChangePassword;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @tags Auth
 */
class AuthController extends Controller
{
    /**
     * Log in a device
     *
     * First login requires internet. Returns a bearer token scoped to this device; it expires
     * after 90 days without use (every authenticated request extends it). Failures never say
     * whether the username exists. Limited to 5 attempts per minute per username and IP.
     *
     * If `user.must_change_password` is true the token only works for `/auth/me`,
     * `/auth/change-password` and `/auth/logout` until the password is changed.
     */
    public function login(Request $request, LoginDevice $login): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $token = $login->execute($data['username'], $data['password'], $data['device_name']);

        /** @var User $user */
        $user = $token->accessToken->tokenable;

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($user),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Log out
     *
     * Revokes the token of the calling device only.
     */
    public function logout(Request $request): Response
    {
        /** @var mixed $token a PersonalAccessToken for device logins */
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            Audit::record('logout', 'user logged out', $request->user(), ['device_name' => $token->name]);
            $token->delete();
        }

        return response()->noContent();
    }

    /**
     * Current user
     *
     * Also the way for the app to learn about a forced password change after login.
     */
    public function me(Request $request): UserResource
    {
        $user = $request->user();
        assert($user instanceof User);

        return new UserResource($user);
    }

    /**
     * Change own password
     *
     * Clears a forced change and revokes the user's other devices; this device stays logged in.
     */
    public function changePassword(Request $request, ChangePassword $change): Response
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();
        assert($user instanceof User);

        /** @var mixed $current a PersonalAccessToken for device logins */
        $current = $user->currentAccessToken();
        $change->execute($user, $data['current_password'], $data['password'], $current instanceof PersonalAccessToken ? $current->id : null);

        return response()->noContent();
    }
}
