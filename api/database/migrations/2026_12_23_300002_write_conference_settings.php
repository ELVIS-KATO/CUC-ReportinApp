<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2 (D80–D82, L2–L9): the values the code used to hard-code become each conference's
 * settings rows, so every screen, print and dashboard answers as before. Frozen constants, query
 * builder only (no app code). Inserts only missing rows; an existing row is never overwritten.
 */
return new class extends Migration
{
    private const POLICY_NOTE = 'Phase 2: was the code default';

    /** Today's mapping of dashboard figures to forms and fields (DashboardService, ChurchFiguresController, SubmissionService, DistrictReportsController at phase 1). */
    private const FIGURES = [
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
    private const UGX_DENOMINATIONS = [50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50];

    private const KEYS = [
        'org.short_name', 'org.app_name', 'org.reference_prefix', 'pdf.office_use_label', 'pdf.footer_text',
        'calendar.timezone', 'languages.enabled', 'money.denominations', 'dashboard.figures',
        'exports.assembled_forms', 'backups.file_prefix',
    ];

    public function up(): void
    {
        $now = now();
        foreach (DB::table('conferences')->orderBy('id')->get(['id', 'slug', 'settings']) as $conference) {
            $settings = json_decode((string) $conference->settings, true);
            $slug = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) $conference->slug));
            $short = is_array($settings) && is_string($settings['short_name'] ?? null) && $settings['short_name'] !== ''
                ? $settings['short_name'] : $slug;
            $hasUgx = DB::table('currencies')->where('conference_id', $conference->id)->where('code', 'UGX')->whereNull('deleted_at')->exists();

            $values = [
                'org.short_name' => $short,
                'org.app_name' => $short.' Reporting',
                // References read as before: CUC-…, DEMO-… (the old code used the slug).
                'org.reference_prefix' => strtoupper($short) === $slug ? '{short_name}' : $slug,
                'pdf.office_use_label' => '— for {short_name} office use',
                'pdf.footer_text' => 'Generated from the {short_name} reporting system',
                'calendar.timezone' => 'Africa/Kampala',
                'languages.enabled' => ['en', 'lg'],
                'money.denominations' => $hasUgx ? ['UGX' => self::UGX_DENOMINATIONS] : [],
                'dashboard.figures' => self::FIGURES,
                'exports.assembled_forms' => ['womens_ministries_q'],
                'backups.file_prefix' => 'cuc-backup-',
            ];
            foreach ($values as $key => $value) {
                $exists = DB::table('settings')->where('conference_id', $conference->id)->where('key', $key)->whereNull('deleted_at')->exists();
                if (! $exists) {
                    DB::table('settings')->insert([
                        'conference_id' => $conference->id, 'key' => $key, 'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            $policy = DB::table('reporting_policies')->where('conference_id', $conference->id)->where('scope', 'cycle')
                ->where('cycle', 'quarterly')->where('key', 'send_gate_monthly_forms')->whereNull('deleted_at')->exists();
            if (! $policy) {
                DB::table('reporting_policies')->insert([
                    'conference_id' => $conference->id, 'scope' => 'cycle', 'cycle' => 'quarterly', 'form_id' => null,
                    'key' => 'send_gate_monthly_forms', 'value' => json_encode(['church_monthly']),
                    'effective_from' => '2000-01-01', 'note' => self::POLICY_NOTE, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', self::KEYS)->delete();
        DB::table('reporting_policies')->where('key', 'send_gate_monthly_forms')->where('note', self::POLICY_NOTE)->delete();
    }
};
