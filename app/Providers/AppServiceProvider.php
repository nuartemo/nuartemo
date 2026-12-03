<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        // Contas SUAP novas entram como estudante: ferramentas internas ficam restritas.
        Gate::define('erd.access', fn (User $user): bool => $user->isAdmin());
        Gate::define('manage-events', fn (User $user): bool => $user->isManager());
        Gate::define('manage-settings', fn (User $user): bool => $user->isManager());

        RateLimiter::for('panel-writes', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->user()?->id));
    }
}
