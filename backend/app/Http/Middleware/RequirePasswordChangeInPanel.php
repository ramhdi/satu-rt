<?php

namespace App\Http\Middleware;

use App\Filament\Pages\ChangePassword;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sends a user with a temporary password to the change-password page until they have set their own. */
class RequirePasswordChangeInPanel
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $target = ChangePassword::getUrl();

        if ($user !== null && $user->must_change_password && ! $request->is('admin/ganti-kata-sandi', 'admin/logout', 'livewire/*', 'livewire-*/*')) {
            return redirect($target);
        }

        return $next($request);
    }
}
