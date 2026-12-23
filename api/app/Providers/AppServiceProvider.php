<?php

namespace App\Providers;

use App\Services\ReportingRules;
use App\Support\CurrentConference;
use App\Support\IdleTokens;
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
        $this->app->scoped(CurrentConference::class);
        // Per-request memo of reporting-policy values (D33-D35).
        $this->app->scoped(ReportingRules::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        IdleTokens::register();

        // Forgot and reset password share one budget: 5 requests a minute per IP address (D46).
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by('password-reset:'.$request->ip()));
        // Changing a password checks the current one: 6 tries a minute per account (D46, D76).
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(6)->by('password-change:'.($request->user()?->id ?? $request->ip())));
    }
}
