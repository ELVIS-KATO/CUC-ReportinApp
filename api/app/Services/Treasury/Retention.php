<?php

namespace App\Services\Treasury;

use App\Models\AuditFinding;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Conference;
use App\Models\Giver;
use App\Models\Submission;
use App\Models\SubmissionChange;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ConferenceClock;
use App\Support\Owner\PortalAccess;
use App\Support\Settings\Registry;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The givers' retention (D47, L303.6): cash-book rows older than `privacy.retention.giving_rows`
 * years after the year of the gift lose the giver's name. Amounts and totals stay. Without
 * `privacy.retention_confirmed` (set by a system owner) it only counts what it would do. D101
 * (L342.6): while the rule's action is `keep`, the default, nothing is removed or counted.
 */
final class Retention
{
    public const ANONYMISED = ['anonymised' => true];

    /**
     * L340.8: when the monthly `privacy:retention` runs: this day of the month at this time, in the
     * schedule's clock (`ConferenceClock::scheduleTimezone()`). `routes/console.php` schedules it
     * from these, and the portal's confirm page names the next run from them, so they cannot drift.
     */
    public const RUN_DAY = 1;

    public const RUN_TIME = '03:30';

    /** A confirmation's fields (D47, L303.6): the same for the API and the owner portal (L340.4). */
    public const CONFIRM_RULES = [
        'conference_id' => ['required', 'integer'],
        'confirmed' => ['required', 'boolean'],
        'note' => ['required', 'string', 'min:2', 'max:500'],
    ];

    /**
     * A system owner confirms the retention period of a conference, or withdraws the confirmation
     * (D47, L303.6). The monthly job removes names only while it is confirmed. Audited
     * `privacy.retention.confirm {confirmed, note}`; the portal's entry adds `via: portal` (L340.4).
     *
     * @param  array<string, mixed>  $input  the fields of CONFIRM_RULES
     * @param  array<string, string>  $attributes  the fields' names in a refusal (the portal's, L283.16)
     * @return array{conference_id: int, confirmed: bool}
     */
    public static function confirm(User $actor, array $input, array $attributes = []): array
    {
        abort_unless(PortalAccess::isOwner($actor), 403);
        $data = Validator::make($input, self::CONFIRM_RULES, attributes: $attributes)->validate();
        $conference = Conference::query()->findOrFail((int) $data['conference_id']);
        $confirmed = (bool) $data['confirmed'];
        DB::transaction(function () use ($actor, $conference, $confirmed, $data) {
            Settings::instance()->write((int) $conference->id, 'privacy.retention_confirmed', $confirmed);
            AuditLogger::record('privacy.retention.confirm', (int) $conference->id, $actor->id, 'conference', $conference->id, [
                'confirmed' => $confirmed, 'note' => mb_substr(trim((string) $data['note']), 0, 500),
            ]);
        });
        Settings::instance()->forget((int) $conference->id);

        return ['conference_id' => (int) $conference->id, 'confirmed' => $confirmed];
    }

    /**
     * L340.4: each conference's retention as set and whether it is confirmed (state()), for the
     * owner portal.
     *
     * @return list<array<string, mixed>>
     */
    public static function states(): array
    {
        return Conference::query()->orderBy('name')->get(['id', 'name'])->map(fn (Conference $c) => self::state($c))->all();
    }

    /**
     * L340.4, L340.6: a conference's retention as set (per record type: years and action), whether it
     * is confirmed, its last change (when, and whether by hand or because the period was shortened)
     * and what the next run reaches (L340.8): the rows before `cutoff` as that run works it out at
     * `next_run_at`, so the gifts of `last_year` and earlier. No names and no counts of rows.
     *
     * @return array{id: int, name: string, rules: list<array{type: string, years: int, action: string}>, kept: bool, confirmed: bool, changed_at: ?CarbonImmutable, change: ?string, next_run_at: CarbonImmutable, cutoff: string, last_year: int}
     */
    public static function state(Conference $conference): array
    {
        $settings = Settings::instance();
        $default = (array) Settings::defaultOf('privacy.retention');
        $kept = (array) $settings->get('privacy.retention', (int) $conference->id);
        $rules = [];
        foreach (Registry::RETENTION_TYPES as $type) {
            $rule = (array) ($kept[$type] ?? $default[$type] ?? []);
            $rules[] = ['type' => $type, 'years' => (int) ($rule['years'] ?? 0), 'action' => (string) ($rule['action'] ?? '')];
        }
        $last = AuditLog::query()->where('conference_id', $conference->id)->where('action', 'privacy.retention.confirm')
            ->latest('id')->first(['id', 'meta', 'created_at']);
        $next = self::nextRunAt();
        $cutoff = self::cutoff((int) $conference->id, $next);

        return [
            'id' => (int) $conference->id,
            'name' => (string) $conference->name,
            'rules' => $rules,
            // D101 (L342.6): every rule keeps, so the monthly job removes nothing, confirmed or not.
            'kept' => collect($rules)->every(fn (array $r) => $r['action'] === 'keep'),
            'confirmed' => $settings->get('privacy.retention_confirmed', (int) $conference->id) === true,
            'changed_at' => $last?->created_at === null ? null : CarbonImmutable::instance($last->created_at),
            'change' => match (true) {
                $last === null => null,
                ($last->meta['reason'] ?? null) === 'retention_lowered' => 'lowered',
                ($last->meta['confirmed'] ?? false) === true => 'confirmed',
                default => 'withdrawn',
            },
            'next_run_at' => $next,
            'cutoff' => $cutoff,
            'last_year' => (int) substr($cutoff, 0, 4) - 1,
        ];
    }

    /**
     * The first day a run keeps, worked out on the conference's date at $at (default now, as the
     * monthly run does): rows are kept for `years` years after the year of the gift, so a gift of
     * 2019 with 7 years goes in 2027 (cutoff 2020-01-01 that year).
     */
    public static function cutoff(int $conferenceId, ?CarbonInterface $at = null): string
    {
        $years = (int) (((array) Settings::instance()->get('privacy.retention', $conferenceId))['giving_rows']['years']
            ?? ((array) Settings::defaultOf('privacy.retention'))['giving_rows']['years'] ?? 5);
        $today = $at === null ? ConferenceClock::today($conferenceId)
            : CarbonImmutable::instance($at)->setTimezone(ConferenceClock::timezone($conferenceId))->toDateString();

        return CarbonImmutable::parse($today)->startOfYear()->subYears(max(1, $years))->toDateString();
    }

    /**
     * L340.8: when the scheduled run next starts after $from (default now): RUN_DAY at RUN_TIME in
     * the schedule's clock, this month's while it is still ahead, else next month's.
     */
    public static function nextRunAt(?CarbonInterface $from = null): CarbonImmutable
    {
        $now = CarbonImmutable::instance($from ?? CarbonImmutable::now())->setTimezone(ConferenceClock::scheduleTimezone());
        [$hour, $minute] = array_map('intval', explode(':', self::RUN_TIME));
        $run = $now->setDay(self::RUN_DAY)->setTime($hour, $minute);

        return $run->greaterThan($now) ? $run : $run->addMonthNoOverflow();
    }

    /**
     * D101 (L342.6): the action of the giving rows' rule, `keep` (nothing is removed) or `anonymise`.
     */
    public static function action(int $conferenceId): string
    {
        $rule = (array) (((array) Settings::instance()->get('privacy.retention', $conferenceId))['giving_rows'] ?? []);

        return in_array($rule['action'] ?? null, Registry::RETENTION_ACTIONS, true) ? (string) $rule['action'] : 'keep';
    }

    /**
     * While the action is `keep` (D101) nothing is read or changed, whatever the confirmation says:
     * the run answers `kept` and its audit entry says so.
     *
     * @return array{kept: bool, confirmed: bool, cutoff: string, rows: int, givers: int, by_church: array<int, array<int, int>>}
     */
    public static function run(int $conferenceId): array
    {
        $confirmed = Settings::instance()->get('privacy.retention_confirmed', $conferenceId) === true;
        $cutoff = self::cutoff($conferenceId);
        if (self::action($conferenceId) === 'keep') {
            AuditLogger::record('privacy.retention.run', $conferenceId, null, 'conference', $conferenceId, [
                'kept' => true, 'rows' => 0, 'givers' => 0,
            ]);

            return ['kept' => true, 'confirmed' => $confirmed, 'cutoff' => $cutoff, 'rows' => 0, 'givers' => 0, 'by_church' => []];
        }

        $rows = 0;
        $byChurch = [];
        $touchedGivers = [];
        Church::query()->withTrashed()->where('conference_id', $conferenceId)->orderBy('id')
            ->each(function (Church $church) use ($cutoff, $confirmed, &$rows, &$byChurch, &$touchedGivers) {
                foreach (GiverRows::submissions($church, false, null, null) as $submission) {
                    $sabbath = GiverRows::sabbathOf($submission->period);
                    if ($sabbath === null || $sabbath >= $cutoff) {
                        continue;
                    }
                    $tables = GiverRows::tables((array) $submission->formVersion->definition);
                    [$answers, $count, $ids] = self::strip((array) $submission->answers, $tables);
                    if ($count === 0) {
                        continue;
                    }
                    $rows += $count;
                    $year = (int) substr($sabbath, 0, 4);
                    $byChurch[$church->id][$year] = ($byChurch[$church->id][$year] ?? 0) + $count;
                    $touchedGivers += array_fill_keys($ids, true);
                    if ($confirmed) {
                        self::apply($submission, $answers, $tables);
                    }
                }
            });

        $givers = 0;
        if ($confirmed && $touchedGivers !== []) {
            $givers = self::anonymiseGivers(array_keys($touchedGivers), $cutoff);
            AuditLogger::record('privacy.retention.run', $conferenceId, null, 'conference', $conferenceId, [
                'rows' => $rows, 'givers' => $givers, 'cutoff' => $cutoff,
            ]);
        }

        return ['kept' => false, 'confirmed' => $confirmed, 'cutoff' => $cutoff, 'rows' => $rows, 'givers' => $givers, 'by_church' => $byChurch];
    }

    /**
     * The answers with every named giver cell of the cash books replaced, the count and the ids.
     *
     * @return array{0: array, 1: int, 2: list<int>}
     */
    private static function strip(array $answers, array $tables): array
    {
        $count = 0;
        $ids = [];
        foreach ($tables as $table) {
            foreach ((array) ($answers[$table['section']] ?? []) as $i => $row) {
                $cell = is_array($row) ? ($row[$table['giver']] ?? null) : null;
                if (! is_array($cell) || ! isset($cell['giver_id'])) {
                    continue;
                }
                $ids[] = (int) $cell['giver_id'];
                $answers[$table['section']][$i][$table['giver']] = self::ANONYMISED;
                $count++;
            }
        }
        // L319.8: a version move keeps removed answers under `_meta.removed`; a giver cell there goes too.
        if (is_array($answers['_meta']['removed'] ?? null)) {
            $answers['_meta']['removed'] = self::stripCells($answers['_meta']['removed'], $count, $ids);
        }

        return [$answers, $count, array_values(array_unique($ids))];
    }

    /**
     * Every giver cell (`{giver_id, …}`) anywhere in $value replaced by the anonymised cell.
     *
     * @param  list<int>  $ids
     */
    private static function stripCells(array $value, int &$count, array &$ids): array
    {
        foreach ($value as $key => $item) {
            if (! is_array($item)) {
                continue;
            }
            if (isset($item['giver_id']) && is_numeric($item['giver_id'])) {
                $ids[] = (int) $item['giver_id'];
                $value[$key] = self::ANONYMISED;
                $count++;
            } else {
                $value[$key] = self::stripCells($item, $count, $ids);
            }
        }

        return $value;
    }

    private static function apply(Submission $submission, array $answers, array $tables): void
    {
        DB::transaction(function () use ($submission, $answers, $tables) {
            Submission::query()->whereKey($submission->id)->update(['answers' => json_encode($answers, JSON_UNESCAPED_UNICODE)]);
            SubmissionRevision::query()->where('submission_id', $submission->id)->get(['id', 'snapshot'])
                ->each(function (SubmissionRevision $revision) use ($tables) {
                    $snapshot = (array) $revision->snapshot;
                    // L315.5.3: an edit's revision keeps the answers before it too.
                    $count = 0;
                    foreach (['answers', 'previous_answers'] as $part) {
                        if (! is_array($snapshot[$part] ?? null)) {
                            continue;
                        }
                        [$stripped, $n] = self::strip($snapshot[$part], $tables);
                        if ($n > 0) {
                            $snapshot[$part] = $stripped;
                            $count += $n;
                        }
                    }
                    if ($count > 0) {
                        SubmissionRevision::query()->whereKey($revision->id)->update(['snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE)]);
                    }
                });
            // L315.5.3: a finding's correction of a giver cell keeps the old and the new giver.
            AuditFinding::withoutGlobalScope('conference')->where('submission_id', $submission->id)->whereNotNull('correction')->get(['id', 'correction'])
                ->each(function (AuditFinding $finding) use ($tables) {
                    $correction = (array) $finding->correction;
                    $path = (string) ($correction['path'] ?? '');
                    foreach ($tables as $table) {
                        // L336.8: the row by its place or by its id.
                        if (preg_match('/^'.preg_quote($table['section'], '/').'\.(\d+|~[a-z0-9]{10})\.'.preg_quote($table['giver'], '/').'$/', $path) !== 1) {
                            continue;
                        }
                        foreach (['old', 'new'] as $side) {
                            if (is_array($correction[$side] ?? null) && isset($correction[$side]['giver_id'])) {
                                $correction[$side] = self::ANONYMISED;
                            }
                        }
                        AuditFinding::withoutGlobalScope('conference')->whereKey($finding->id)->update(['correction' => json_encode($correction, JSON_UNESCAPED_UNICODE)]);
                    }
                });
            // The change log keeps old and new values of a cell: a giver cell loses its name too.
            foreach ($tables as $table) {
                SubmissionChange::query()->where('submission_id', $submission->id)
                    ->where('field_path', 'like', $table['section'].'.%.'.$table['giver'])
                    ->update(['old_value' => json_encode(self::ANONYMISED), 'new_value' => json_encode(self::ANONYMISED)]);
            }
        });
    }

    /** A giver whose rows are all gone keeps the entry with an empty name (L303.6). */
    private static function anonymiseGivers(array $ids, string $cutoff): int
    {
        $count = 0;
        Giver::query()->withTrashed()->whereIn('id', $ids)->whereNull('anonymised_at')->get()
            ->each(function (Giver $giver) use ($cutoff, &$count) {
                $left = collect(GiverRows::rowsOf($giver))->contains(fn (array $row) => $row['sabbath'] !== null && $row['sabbath'] >= $cutoff);
                if (! $left && $giver->created_at !== null && $giver->created_at->toDateString() < $cutoff) {
                    $giver->forceFill(['name' => '', 'name_normalised' => '', 'anonymised_at' => now()])->save();
                    $count++;
                }
            });

        return $count;
    }
}
