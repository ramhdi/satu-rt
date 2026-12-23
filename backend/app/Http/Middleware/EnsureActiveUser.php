<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deactivating a user already deletes their tokens; this is the belt-and-braces check. The
 * app treats 401 as "wipe this device" (spec §11).
 */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->is_active) {
            $user->tokens()->delete();

            return response()->json(['message' => 'Akun dinonaktifkan.', 'code' => 'unauthenticated'], 401);
        }

        return $next($request);
    }
}
