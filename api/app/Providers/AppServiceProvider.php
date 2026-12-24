<?php

namespace App\Providers;

use App\Services\ReportingRules;
use App\Services\Structure\StructureTimeline;
use App\Services\Translations\Terms;
use App\Support\CurrentConference;
use App\Support\IdleTokens;
use App\Support\Settings\Settings;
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
        // Per-request memo of conference settings (L2).
        $this->app->scoped(Settings::class);
        $this->app->scoped(Terms::class);
        // Per-request memo of the dated structure: placements and retirements (L17, L19).
        $this->app->scoped(StructureTimeline::class);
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
        // Public configuration and translations (L12, L16): 60 a minute per IP address.
        RateLimiter::for('config', fn (Request $request) => Limit::perMinute(60)->by('config:'.$request->ip()));
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(6)->by('password-change:'.($request->user()?->id ?? $request->ip())));
    }
}
