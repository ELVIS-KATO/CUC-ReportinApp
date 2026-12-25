<?php

namespace App\Providers;

use App\Services\Export\PaperPrint;
use App\Services\Export\Qr\QrRenderer;
use App\Services\Export\Qr\SvgQrRenderer;
use App\Services\ReportingRules;
use App\Services\Structure\StructureTimeline;
use App\Services\Translations\Terms;
use App\Support\CurrentConference;
use App\Support\IdleTokens;
use App\Support\Settings\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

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
        // The QR code of printed reports and the paper view (D13, L112, L132): SVG by chillerlan/php-qrcode (D86).
        $this->app->singleton(QrRenderer::class, SvgQrRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        IdleTokens::register();

        // The PDF of a report draws the paper model (L109); the print extras (logo file, verify link,
        // table placement) are derived from it here, so every caller passes only the model.
        View::composer('reports.submission', function (ViewInstance $view) {
            if (! $view->offsetExists('print')) {
                $view->with('print', PaperPrint::extras($view->getData()));
            }
        });

        // Forgot and reset password share one budget: 5 requests a minute per IP address (D46).
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by('password-reset:'.$request->ip()));
        // Changing a password checks the current one: 6 tries a minute per account (D46, D76).
        // Public configuration and translations (L12, L16): 60 a minute per IP address.
        RateLimiter::for('config', fn (Request $request) => Limit::perMinute(60)->by('config:'.$request->ip()));
        // Opening a printed report by its verify code (L112): 30 a minute per user.
        RateLimiter::for('verify', fn (Request $request) => Limit::perMinute(30)->by('verify:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(6)->by('password-change:'.($request->user()?->id ?? $request->ip())));
    }
}
