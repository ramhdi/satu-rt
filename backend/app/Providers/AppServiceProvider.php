<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every audit row says how the change arrived: from a device (API token), from the web
        // panel, or from the console (artisan commands, seeders).
        LogActivityAction::beforeLogging(function (ActivityContract $activity): void {
            /** @var mixed $token */
            $token = request()->user()?->currentAccessToken();

            $extra = $token instanceof PersonalAccessToken
                ? ['via' => 'device', 'device_token_id' => $token->id, 'device_name' => $token->name]
                : ['via' => request()->route() !== null ? 'web' : 'console'];

            if ($activity instanceof Model) {
                // Properties given explicitly (e.g. `via` on login) win over the automatic stamp.
                $existing = $activity->getAttribute('properties');
                $activity->setAttribute('properties', collect([...$extra, ...($existing instanceof Collection ? $existing->all() : [])]));
            }
        });

        // Abilities that are not about one model (spec §3). Record and account abilities are policies.
        Gate::define('export-reports', fn (User $user): bool => $user->is_active);
        Gate::define('view-audit-log', fn (User $user): bool => $user->is_active && $user->role->isAdministrative());
        // Spec §11: 5 attempts per minute per username + IP; the per-IP cap stops one address
        // from trying many usernames.
        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by(strtolower(trim($request->string('username')->toString())).'|'.$request->ip()),
            Limit::perHour(40)->by((string) $request->ip()),
        ]);

        Gate::define('transfer-head', fn (User $user): bool => $user->is_active && $user->role->isAdministrative());
    }
}
