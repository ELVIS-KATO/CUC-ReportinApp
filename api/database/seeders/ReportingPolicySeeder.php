<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Starting reporting-policy rows (D33, D34, docs/p1/DESIGN.md 5.1) for fresh installs and new
 * conferences. Idempotent and additive; query builder only. Migration 000013 keeps its own frozen copy
 * of these rules, so this seeder may evolve. Values not stored here come from the code defaults in
 * App\Services\ReportingRules::DEFAULTS.
 */
class ReportingPolicySeeder extends Seeder
{
    private const LEGACY_FROM = '2000-01-01';

    /** The quarterly send rule changes from "monthlies first" to "after the quarter ends" from Q1 2027 (phase 1 brief). */
    private const QUARTERLY_CHANGE_FROM = '2027-01-01';

    public function run(): void
    {
        foreach (DB::table('conferences')->whereNull('deleted_at')->pluck('id') as $conferenceId) {
            $this->forConference((int) $conferenceId);
        }
    }

    private function forConference(int $conferenceId): void
    {
        $this->put($conferenceId, 'cycle', 'quarterly', null, 'send_gate', 'after_monthlies', self::LEGACY_FROM, 'Rule before phase 1');
        $this->put($conferenceId, 'cycle', 'quarterly', null, 'send_gate', 'after_period_end', self::QUARTERLY_CHANGE_FROM, 'Phase 1 default');
        // The monthly forms a quarterly report waits for (D33): CUC's church grid (was the code default).
        $this->put($conferenceId, 'cycle', 'quarterly', null, 'send_gate_monthly_forms', ['church_monthly'], self::LEGACY_FROM, 'Phase 2: was the code default');

        $setting = fn (string $key) => json_decode((string) DB::table('settings')->where('conference_id', $conferenceId)
            ->where('key', $key)->whereNull('deleted_at')->value('value'), true);

        $offset = $setting('reporting.due_offset_days');
        if (is_numeric($offset)) {
            foreach (['monthly', 'quarterly', 'biannual'] as $cycle) {
                $this->put($conferenceId, 'cycle', $cycle, null, 'due_rule', ['type' => 'days_after_end', 'days' => (int) $offset], self::LEGACY_FROM, 'Copied from reporting.due_offset_days');
            }
        }
        $before = $setting('reporting.reminder_days_before');
        $after = $setting('reporting.reminder_days_after');
        if (is_array($before) || is_array($after)) {
            // An emptied list meant "no reminders of that kind": that side becomes 0, both emptied
            // switch reminders off, so nothing the admin turned off comes back.
            $side = fn (mixed $list, int $default) => match (true) {
                ! is_array($list) => $default,
                $list === [] => 0,
                default => max(array_map('intval', $list)),
            };
            $value = [
                'start_days_before' => $side($before, 7),
                'every_days' => 1,
                'continue_days_after' => $side($after, 5),
                'weekdays' => null,
                'enabled' => ! ($before === [] && $after === []),
            ];
            foreach (['monthly', 'quarterly', 'biannual'] as $cycle) {
                $this->put($conferenceId, 'cycle', $cycle, null, 'reminders', $value, self::LEGACY_FROM, 'Copied from reporting.reminder_days_*');
            }
        }

        foreach (DB::table('forms')->where('conference_id', $conferenceId)->whereNull('deleted_at')->get(['id', 'due_rule']) as $form) {
            $rule = json_decode((string) $form->due_rule, true);
            if (is_array($rule) && isset($rule['offset_days']) && is_numeric($rule['offset_days'])) {
                $this->put($conferenceId, 'form', null, (int) $form->id, 'due_rule', ['type' => 'days_after_end', 'days' => (int) $rule['offset_days']], self::LEGACY_FROM, 'Copied from forms.due_rule');
            }
        }
    }

    private function put(int $conferenceId, string $scope, ?string $cycle, ?int $formId, string $key, mixed $value, string $from, string $note): void
    {
        $exists = DB::table('reporting_policies')->where('conference_id', $conferenceId)->where('scope', $scope)
            ->where('cycle', $cycle)->where('form_id', $formId)->where('key', $key)->where('effective_from', $from)
            ->whereNull('deleted_at')->exists();
        if ($exists) {
            return;
        }
        DB::table('reporting_policies')->insert([
            'conference_id' => $conferenceId, 'scope' => $scope, 'cycle' => $cycle, 'form_id' => $formId,
            'key' => $key, 'value' => json_encode($value), 'effective_from' => $from, 'note' => $note,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
