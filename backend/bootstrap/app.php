<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\SlideTokenExpiry;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy (production) the client address is in X-Forwarded-For; without trusting the
        // proxy every client looks like the proxy and the login throttle (per IP) would lock everybody out
        // together. TRUSTED_PROXIES: comma-separated addresses/CIDRs, or `*`. Empty (dev): trust none.
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies === ['*'] ? '*' : $proxies);
        }

        $middleware->alias([
            'active' => EnsureActiveUser::class,
            'slide-token' => SlideTokenExpiry::class,
            'password-changed' => EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Laravel turns a denied policy/gate (AuthorizationException) into AccessDeniedHttpException
        // before render callbacks run, so that is the type to catch for 403.
        // Stable `code` values: the mobile app wipes the device on `unauthenticated` (spec §11).
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Sesi berakhir. Silakan masuk kembali.', 'code' => 'unauthenticated'], 401)
            : null);
        $exceptions->render(fn (AccessDeniedHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Anda tidak berhak melakukan tindakan ini.', 'code' => 'forbidden'], 403)
            : null);
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Terlalu banyak percobaan. Coba lagi nanti.', 'code' => 'too_many_requests'], 429, $e->getHeaders())
            : null);
    })->create();
