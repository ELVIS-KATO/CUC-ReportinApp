<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\CurrentConference;
use Illuminate\Database\Seeder;

/**
 * CUC's own settings values (D80, D81, D82, L2–L9) for fresh installs and new conferences; the
 * registry in code holds only neutral defaults. Additive and idempotent: a row that exists is never
 * changed. Migration 2026_12_23_300002 keeps its own frozen copy for existing databases.
 */
class ConferenceSettingsSeeder extends Seeder
{
    /** Dashboard figures and the forms the code reads (D81, L9). */
    public const FIGURES = [
        'membership' => ['form_key' => 'secretary_stats_q', 'field_key' => 'stats.6'],
        'baptisms' => ['form_key' => 'secretary_stats_q', 'field_key' => 'stats.4a'],
        'seventh_sabbath' => ['form_key' => 'secretary_stats_q', 'field_key' => 'stats.16b'],
        'tithe_received' => ['form_key' => 'church_tithe_q', 'field_key' => 'tithe.total_received'],
        'tithe_remitted' => ['form_key' => 'church_tithe_q', 'field_key' => 'tithe.total_remitted'],
        'statistics_report' => ['form_key' => 'secretary_stats_q'],
        'church_grid' => ['form_key' => 'church_monthly'],
        'presidents_report' => ['form_key' => 'church_monthly'],
        'district_monthly_report' => ['form_key' => 'district_monthly'],
    ];

    /** The paper Cash Declaration's UGX notes and coins (INVENTORY row 18, L5). */
    public const UGX_DENOMINATIONS = [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50];

    /** @return array<string, mixed> */
    public static function values(string $shortName): array
    {
        return [
            'org.short_name' => $shortName,
            'org.app_name' => $shortName.' Reporting',
            'org.reference_prefix' => '{short_name}',
            'pdf.office_use_label' => '— for {short_name} office use',
            'pdf.footer_text' => 'Generated from the {short_name} reporting system',
            'calendar.timezone' => 'Africa/Kampala',
            'languages.enabled' => ['en', 'lg'],
            'money.denominations' => ['UGX' => self::UGX_DENOMINATIONS],
            'dashboard.figures' => self::FIGURES,
            'exports.assembled_forms' => ['womens_ministries_q'],
            'backups.file_prefix' => 'cuc-backup-',
            'session.idle_timeout_minutes' => 120,
        ];
    }

    public static function forConference(int $conferenceId, string $shortName): void
    {
        app(CurrentConference::class)->within($conferenceId, function () use ($conferenceId, $shortName) {
            foreach (self::values($shortName) as $key => $value) {
                Setting::query()->firstOrCreate(['key' => $key], ['conference_id' => $conferenceId, 'value' => $value]);
            }
        });
    }
}
