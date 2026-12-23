<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D33, D34, D35: send gates, due dates, reminders and the edit window are effective-dated settings
 * per cycle with optional per-form overrides. A change applies from the next period only. Starting
 * rows: today's values (copied from settings and forms.due_rule) and the quarterly change to
 * "after the period ends" from Q1 2027.
 *
 * The starting rows are written here with the query builder from values frozen in this file, so a
 * later change to ReportingPolicySeeder (fresh installs) never changes what this migration did. The
 * unique key uses a generated non-null policy_key: cycle is null on form rows and form_id on cycle
 * rows, and MySQL treats NULLs as distinct in a unique index.
 */
return new class extends Migration
{
    private const LEGACY_FROM = '2000-01-01';

    /** The quarterly send rule changes from "monthlies first" to "after the quarter ends" from Q1 2027. */
    private const QUARTERLY_CHANGE_FROM = '2027-01-01';

    /** The cycles the old single settings applied to. */
    private const LEGACY_CYCLES = ['monthly', 'quarterly', 'biannual'];

    public function up(): void
    {
        Schema::create('reporting_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conference_id')->constrained();
            $table->string('scope', 8);
            $table->string('cycle', 16)->nullable();
            $table->foreignId('form_id')->nullable()->constrained();
            $table->string('key', 48);
            $table->json('value');
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedTinyInteger('alive_key')->nullable()->storedAs('if(deleted_at is null, 1, null)');
            $table->string('policy_key', 48)->storedAs("concat(scope, ':', coalesce(cycle, ''), ':', coalesce(form_id, 0))");
            $table->unique(['conference_id', 'policy_key', 'key', 'effective_from', 'alive_key'], 'reporting_policies_unique');
        });

        foreach (DB::table('conferences')->whereNull('deleted_at')->pluck('id') as $conferenceId) {
            $this->startingRows((int) $conferenceId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_policies');
    }

    private function startingRows(int $conferenceId): void
    {
        $this->put($conferenceId, 'cycle', 'quarterly', null, 'send_gate', 'after_monthlies', self::LEGACY_FROM, 'Rule before phase 1');
        $this->put($conferenceId, 'cycle', 'quarterly', null, 'send_gate', 'after_period_end', self::QUARTERLY_CHANGE_FROM, 'Phase 1 default');

        $setting = fn (string $key) => json_decode((string) DB::table('settings')->where('conference_id', $conferenceId)
            ->where('key', $key)->whereNull('deleted_at')->value('value'), true);

        $offset = $setting('reporting.due_offset_days');
        if (is_numeric($offset)) {
            foreach (self::LEGACY_CYCLES as $cycle) {
                $this->put($conferenceId, 'cycle', $cycle, null, 'due_rule', ['type' => 'days_after_end', 'days' => (int) $offset], self::LEGACY_FROM, 'Copied from reporting.due_offset_days');
            }
        }
        $before = $setting('reporting.reminder_days_before');
        $after = $setting('reporting.reminder_days_after');
        if (is_array($before) || is_array($after)) {
            foreach (self::LEGACY_CYCLES as $cycle) {
                $this->put($conferenceId, 'cycle', $cycle, null, 'reminders', self::reminders($before, $after), self::LEGACY_FROM, 'Copied from reporting.reminder_days_*');
            }
        }

        foreach (DB::table('forms')->where('conference_id', $conferenceId)->whereNull('deleted_at')->get(['id', 'due_rule']) as $form) {
            $rule = json_decode((string) $form->due_rule, true);
            if (is_array($rule) && isset($rule['offset_days']) && is_numeric($rule['offset_days'])) {
                $this->put($conferenceId, 'form', null, (int) $form->id, 'due_rule', ['type' => 'days_after_end', 'days' => (int) $rule['offset_days']], self::LEGACY_FROM, 'Copied from forms.due_rule');
            }
        }
    }

    /**
     * The old settings held lists of single days before and after the due date; an empty list meant
     * "no reminders of that kind". Mapped to the daily window from the largest "before" to the largest
     * "after" (code defaults 7 and 5 for a side that was never set); an emptied side becomes 0, and
     * both emptied switch reminders off (`enabled: false`), so nothing the admin turned off comes back.
     */
    public static function reminders(mixed $before, mixed $after): array
    {
        $side = fn (mixed $list, int $default) => match (true) {
            ! is_array($list) => $default,
            $list === [] => 0,
            default => max(array_map('intval', $list)),
        };

        return [
            'start_days_before' => $side($before, 7),
            'every_days' => 1,
            'continue_days_after' => $side($after, 5),
            'weekdays' => null,
            'enabled' => ! ($before === [] && $after === []),
        ];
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
};
