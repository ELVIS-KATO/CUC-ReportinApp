<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Translation;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\Translations\Terms;
use App\Services\Translations\TranslationVersion;
use App\Support\Settings\Registry;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Public configuration (L16) and translations (L12): what the sign-in and registration screens
 * need before anyone signs in, and with a valid token what every screen needs. Never secrets,
 * never report figures.
 */
class ConfigController extends Controller
{
    public function config(Request $request): JsonResponse
    {
        $user = $this->signedIn();
        $settings = Settings::instance();
        $conferenceId = $user?->conference_id ?? $settings->homeConferenceId();
        abort_if($conferenceId === null, 404);
        $conference = $settings->conference($conferenceId);
        abort_if($conference === null, 404);

        $body = [
            'organisation' => [
                'name' => $conference->name,
                'short_name' => (string) $settings->get('org.short_name', $conferenceId),
                'app_name' => (string) $settings->get('org.app_name', $conferenceId),
                'logo_url' => SettingsService::logoUrl($conference->logo_path),
                'letterhead' => [
                    'address' => (string) $settings->get('org.letterhead.address', $conferenceId),
                    'phone' => (string) $settings->get('org.letterhead.phone', $conferenceId),
                    'email' => (string) $settings->get('org.letterhead.email', $conferenceId),
                    'website' => (string) $settings->get('org.letterhead.website', $conferenceId),
                ],
            ],
            'languages' => self::languages($conferenceId),
            'translations_version' => TranslationVersion::for($conferenceId),
        ];

        if ($user !== null) {
            $code = (string) $settings->get('money.default_currency', $conferenceId);
            $currency = Currency::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('code', $code)->first();
            $body['signed_in'] = [
                'currency' => ['code' => $code, 'symbol' => $currency?->symbol ?? $code, 'decimals' => (int) ($currency?->decimals ?? 2)],
                'calendar' => [
                    'timezone' => $settings->timezone($conferenceId),
                    'week_start' => $settings->get('calendar.week_start', $conferenceId),
                    'fiscal_year_start_month' => (int) $settings->get('calendar.fiscal_year_start_month', $conferenceId),
                    'cycles' => array_values((array) $settings->get('calendar.cycles', $conferenceId)),
                ],
                'denominations' => (object) $settings->get('money.denominations', $conferenceId),
                'fund_columns' => array_values((array) $settings->get('money.fund_columns', $conferenceId)),
            ];
        }

        return response()->json($body);
    }

    public function i18n(Request $request, string $locale): JsonResponse|Response
    {
        $user = $this->signedIn();
        $settings = Settings::instance();
        $conferenceId = $user?->conference_id ?? $settings->homeConferenceId();
        abort_if($conferenceId === null || ! in_array($locale, self::languages($conferenceId)['enabled'], true), 404);

        $version = TranslationVersion::for($conferenceId);
        $etag = '"'.$version.'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'no-cache'];
        if (in_array($etag, $request->getETags(), true)) {
            return response('', 304, $headers);
        }

        $app = Translation::withoutGlobalScope('conference')->where('conference_id', $conferenceId)
            ->where('namespace', 'app')->where('locale', $locale)->orderBy('key')->pluck('value', 'key')->all();

        return response()->json([
            'locale' => $locale,
            'version' => $version,
            'app' => (object) $app,
            'term' => (object) Terms::forLocale((int) $conferenceId, $locale),
        ], 200, $headers);
    }

    /** @return array{enabled: list<string>, default: string} */
    public static function languages(int $conferenceId): array
    {
        $settings = Settings::instance();
        $enabled = array_values(array_intersect(Registry::LANGUAGES, (array) $settings->get('languages.enabled', $conferenceId)));
        $default = (string) $settings->get('languages.default', $conferenceId);
        if ($enabled === []) {
            $enabled = [$default ?: 'en'];
        }

        return ['enabled' => $enabled, 'default' => in_array($default, $enabled, true) ? $default : $enabled[0]];
    }

    /** The bearer token's account when it is valid and approved; never an error (public routes). */
    private function signedIn(): ?User
    {
        $user = Auth::guard('sanctum')->user();

        return $user instanceof User && $user->status === 'approved' && $user->conference_id !== null ? $user : null;
    }
}
