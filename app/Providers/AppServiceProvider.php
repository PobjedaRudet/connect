<?php

namespace App\Providers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Prava u modulu Rizici se računaju jednom po requestu.
        $this->app->scoped(\App\Services\RiskAccess::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
        Vite::prefetch(concurrency: 3);
        Inertia::share([
            'user' => function () {
                return Auth::user();
            },
        ]);

          RateLimiter::for('api', function (Request $request) {
        return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
    });

        RateLimiter::for('terminal-sync', function (Request $request) {
            return Limit::perMinute(600)->by($request->ip());
        });
    }
}
