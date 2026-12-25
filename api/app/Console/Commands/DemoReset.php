<?php

namespace App\Console\Commands;

use App\Models\Conference;
use Database\Seeders\DemoConferenceSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the demo conference from scratch (demo.manage — run by the platform owner from the
 * console, or scheduled). Only rows whose conference_id is the demo conference are touched;
 * the real CUC conference is unreachable by construction and asserted in tests.
 */
class DemoReset extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Wipe and reseed the demo conference (is_demo conferences only)';

    /** Conference-scoped tables, children before parents. Audit rows go too — it is a demo. */
    private const TABLES = [
        'attachments', 'draft_field_edits', 'submission_revisions', 'corrections', 'metrics',
        'submission_receipts', 'submission_changes', 'submission_signoffs', 'edit_requests', 'interventions',
        'app_notifications', 'announcement_reads', 'announcements', 'submissions', 'period_waivers', 'targets',
        'periods', 'reporting_policies', 'form_home_stats', 'form_draft_saves', 'form_version_approvals', 'form_audiences',
        'form_versions', 'form_request_files', 'form_requests', 'forms', 'device_tokens', 'delegations', 'officer_assistants',
        'department_users', 'zone_leaders', 'postings', 'church_placements', 'district_placements', 'churches', 'districts', 'zones', 'structure_types',
        'departments', 'currencies', 'translations', 'settings', 'backups', 'audit_logs', 'users',
    ];

    public function handle(): int
    {
        $conference = Conference::query()->withTrashed()->where('slug', 'demo')->first()
            ?? Conference::query()->where('is_demo', true)->first();
        if ($conference && ! $conference->is_demo) {
            $this->error('Refusing: conference '.$conference->slug.' is not marked is_demo.');

            return self::FAILURE;
        }

        if ($conference) {
            $this->wipe($conference);
        }

        $this->call('db:seed', ['--class' => DemoConferenceSeeder::class]);
        $this->info('Demo conference reset. Accounts use password '.DemoConferenceSeeder::PASSWORD);

        return self::SUCCESS;
    }

    private function wipe(Conference $conference): void
    {
        DB::transaction(function () use ($conference) {
            $id = $conference->id;
            DB::table('forms')->where('conference_id', $id)->update(['current_version_id' => null, 'retire_request_id' => null]);
            foreach (self::TABLES as $table) {
                DB::table($table)->where('conference_id', $id)->delete();
            }
            DB::table('model_has_roles')->where('conference_id', $id)->delete();
            DB::table('model_has_permissions')->where('conference_id', $id)->delete();
            DB::table('roles')->where('conference_id', $id)->delete();
            $conference->forceDelete();
        });
    }
}
