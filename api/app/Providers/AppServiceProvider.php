<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Support\CurrentConference::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Support\IdleTokens::register();

        // Forgot and reset password share one budget: 5 requests a minute per IP address (D46).
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by('password-reset:'.$request->ip()));
    }
}
