<?php

namespace App\Services\Export;

use App\Services\Translations\Terms;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Storage;

/**
 * What every print carries from the conference settings (D80, L3): name, letterhead lines, logo,
 * the office-use label, the footer wording (tokens filled) and the level names in the print's
 * language. Unset lines print nothing.
 */
final class Letterhead
{
    /** The bundled logo the build ships, used when the conference has not uploaded one (L15). */
    private const FALLBACK_LOGOS = ['sda-logo.png', 'sda-logo.placeholder.png'];

    /** @return array<string, mixed> */
    public static function for(int $conferenceId, string $locale = 'en'): array
    {
        $settings = Settings::instance();
        $lines = array_values(array_filter(array_map(
            fn (string $key) => trim((string) $settings->get($key, $conferenceId)),
            ['org.letterhead.address', 'org.letterhead.phone', 'org.letterhead.email', 'org.letterhead.website'],
        ), fn (string $line) => $line !== ''));
        $term = fn (string $key) => Terms::get($conferenceId, $key, $locale);

        return [
            'conference' => (string) $settings->get('org.name', $conferenceId),
            'letterhead' => $lines,
            'logo' => self::logo($conferenceId),
            'office_use_label' => trim($settings->fill((string) $settings->get('pdf.office_use_label', $conferenceId), $conferenceId)),
            'footer_text' => trim($settings->fill((string) $settings->get('pdf.footer_text', $conferenceId), $conferenceId)),
            'level_names' => [
                'zone' => $term('level.zone.one'),
                'station' => $term('level.station.one'),
                'district' => $term('level.district.one'),
                'church' => $term('level.church.one'),
            ],
        ];
    }

    /** Absolute path of the logo to print: the uploaded one (PNG, JPEG, WebP), else the bundled one. */
    public static function logo(int $conferenceId): ?string
    {
        $path = Settings::instance()->conference($conferenceId)?->logo_path;
        if ($path && ! str_ends_with(strtolower($path), '.svg') && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->path($path);
        }
        foreach (self::FALLBACK_LOGOS as $name) {
            $candidate = resource_path('brand/'.$name);
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
