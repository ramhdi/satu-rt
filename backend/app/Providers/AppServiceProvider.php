<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        // Abilities that are not about one model (spec §3). Record and account abilities are policies.
        Gate::define('export-reports', fn (User $user): bool => $user->is_active);
        Gate::define('view-audit-log', fn (User $user): bool => $user->is_active && $user->role->isAdministrative());
        Gate::define('transfer-head', fn (User $user): bool => $user->is_active && $user->role->isAdministrative());
    }
}
