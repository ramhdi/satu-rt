<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sliding expiry: a device that keeps being used never expires; one idle for the TTL does.
 * The row is rewritten at most about once an hour, not on every request.
 */
class SlideTokenExpiry
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $target = now()->addDays((int) config('satu-rt.token_ttl_days'));

            if ($token->expires_at === null || $token->expires_at->lt($target->copy()->subHour())) {
                $token->forceFill(['expires_at' => $target])->save();
            }
        }

        return $next($request);
    }
}
