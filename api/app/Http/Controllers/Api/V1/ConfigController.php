<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\Setting;
use App\Models\Translation;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\System\AppVersions;
use App\Services\System\Maintenance;
use App\Services\System\Releases;
use App\Services\Translations\Terms;
use App\Services\Translations\TranslationVersion;
use App\Support\Settings\Registry;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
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
        // D101 (L342.3): a system owner gets the `signed_in` block of the conference it reads reports of.
        $conferenceId = $user?->conference_id ?? $user?->ownerReadingConferenceId() ?? $settings->homeConferenceId();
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
                // L255: whom to ask for help; L254.1: whether the privacy notice is out.
                'help' => [
                    'name' => (string) $settings->get('help.contact_name', $conferenceId),
                    'phone' => (string) $settings->get('help.contact_phone', $conferenceId),
                    'email' => (string) $settings->get('help.contact_email', $conferenceId),
                ],
                'privacy_published' => self::privacyOf($conferenceId)['text'] !== null,
            ],
            'languages' => self::languages($conferenceId),
            'translations_version' => TranslationVersion::for($conferenceId),
            // Phase 10 (L274.3, L274.4): the forced update, the deployed release and maintenance.
            'app' => self::app(),
            'maintenance' => Maintenance::forConfig(),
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
                // Phase 10 (L279.1): minutes in the background before the app locks.
                'app_lock_minutes' => (int) $settings->get('security.app_lock_minutes', $conferenceId),
            ];
        }

        return response()->json($body);
    }

    /**
     * Phase 10 (L274.4): the minimum version and store link per phone platform, and the release.
     *
     * @return array{min_version: array{android: ?string, ios: ?string}, store_url: array{android: ?string, ios: ?string}, release: array{version: ?string, commit: ?string}|null}
     */
    private static function app(): array
    {
        $release = Releases::current();

        return AppVersions::all() + [
            'release' => $release === null ? null : ['version' => $release['version'], 'commit' => $release['commit']],
        ];
    }

    /** GET /privacy (L254.1, public): the owner's approved privacy notice, null until it is set. */
    public function privacy(): JsonResponse
    {
        $user = $this->signedIn();
        $conferenceId = $user?->conference_id ?? Settings::instance()->homeConferenceId();
        abort_if($conferenceId === null, 404);

        return response()->json(self::privacyOf((int) $conferenceId));
    }

    /** @return array{text: array{en: string, lg: ?string}|null, updated_at: ?string} */
    public static function privacyOf(int $conferenceId): array
    {
        $value = (array) Settings::instance()->get('privacy.policy', $conferenceId);
        $en = trim((string) ($value['en'] ?? ''));
        if ($en === '') {
            return ['text' => null, 'updated_at' => null];
        }
        $lg = trim((string) ($value['lg'] ?? ''));
        $saved = Setting::withoutGlobalScope('conference')->where('conference_id', $conferenceId)->where('key', 'privacy.policy')->value('updated_at');

        return [
            'text' => ['en' => $en, 'lg' => $lg === '' ? null : $lg],
            'updated_at' => $saved === null ? null : Carbon::parse($saved)->toIso8601String(),
        ];
    }

    public function i18n(Request $request, string $locale): JsonResponse|Response
    {
        $user = $this->signedIn();
        $settings = Settings::instance();
        // D101 (L342.3): a system owner gets the `signed_in` block of the conference it reads reports of.
        $conferenceId = $user?->conference_id ?? $user?->ownerReadingConferenceId() ?? $settings->homeConferenceId();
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

        return $user instanceof User && $user->status === 'approved' && ($user->conference_id !== null || $user->ownerReadingConferenceId() !== null) ? $user : null;
    }
}
