<?php

namespace App\Services\Structure;

use App\Forms\Definition;
use App\Models\Church;
use App\Models\District;
use App\Models\Period;
use App\Models\Submission;
use App\Models\SubmissionRow;
use App\Services\SubmissionService;
use Illuminate\Support\Collection;

/**
 * Drafts follow a structure change (L18, L66): for periods starting on or after the change's date,
 * a moved church's own drafts take its new district, a moved district's drafts take its new zone,
 * and a church's row moves between district drafts (with its values and row status). Only drafts
 * are touched: sent and returned reports stay where they were sent (StructureRules makes sure none
 * is for such a period).
 */
final class StructureDrafts
{
    private const ROW_LAYOUTS = ['church_table', 'blocks'];

    /**
     * During a batch (StructureService::batch) the empty rows a new or restored church needs are
     * collected here and added once at the end: church id => earliest date.
     *
     * @var array<int, string>|null
     */
    public static ?array $deferred = null;

    /**
     * A church moved to $toDistrictId from $from. $oldSpans is its placement timeline before the move.
     *
     * @param  list<array{0: ?string, 1: ?string, 2: int}>  $oldSpans
     * @return list<array{submission_id: int, how: string}>
     */
    public static function churchMoved(Church $church, array $oldSpans, int $toDistrictId, string $from): array
    {
        $periods = self::periodsFrom($from);
        if ($periods->isEmpty()) {
            return [];
        }
        $out = [];

        $own = Submission::query()->where('subject_type', 'church')->where('church_id', $church->id)
            ->where('status', 'draft')->whereIn('period_id', $periods->keys())->get();
        foreach ($own as $draft) {
            $start = $periods[$draft->period_id];
            $draft->district_id = $toDistrictId;
            $draft->zone_id = StructureTimeline::zoneOf($toDistrictId, $start) ?? District::query()->whereKey($toDistrictId)->value('zone_id');
            $draft->save();
            $out[] = ['submission_id' => $draft->id, 'how' => 'subject'];
        }

        $rowKey = 'church_'.$church->id;
        $oldDistricts = array_values(array_diff(array_unique(array_map(fn ($s) => $s[2], $oldSpans)), [$toDistrictId]));
        $drafts = $oldDistricts === [] ? collect() : Submission::query()->where('subject_type', 'district')
            ->whereIn('district_id', $oldDistricts)->where('status', 'draft')
            ->whereIn('period_id', $periods->keys())->with('formVersion')->orderBy('id')->get();
        foreach ($drafts as $old) {
            $start = $periods[$old->period_id];
            if (self::parentOn($oldSpans, $start) !== (int) $old->district_id) {
                continue;
            }
            $sections = self::rowSections($old);
            $taken = [];
            $carry = [];
            foreach ($sections as $key) {
                if (isset(($old->answers ?? [])[$key][$rowKey])) {
                    $taken[$key] = $old->answers[$key][$rowKey];
                }
            }
            if ($taken === []) {
                continue;
            }
            foreach (($old->answers['_meta']['carry'] ?? []) as $path => $flag) {
                foreach (array_keys($taken) as $key) {
                    if (str_starts_with((string) $path, "{$key}.{$rowKey}.")) {
                        $carry[$path] = $flag;
                    }
                }
            }
            $rowModel = SubmissionRow::query()->where('submission_id', $old->id)->where('church_id', $church->id)->first();

            SubmissionService::restructureDraft($old, fn (array $answers) => self::withoutRow($answers, array_keys($taken), $rowKey));
            $out[] = ['submission_id' => $old->id, 'how' => 'row'];

            $target = Submission::query()->where('form_id', $old->form_id)->where('period_id', $old->period_id)
                ->where('subject_type', 'district')->where('district_id', $toDistrictId)->first();
            $hasValues = self::rowsHaveValues($taken) || in_array($rowModel?->status, ['in_progress', 'filled'], true);
            if (! $target && $hasValues) {
                $target = self::startDraft($old, $toDistrictId, $start);
            }
            if ($target && $target->status === 'draft') {
                SubmissionService::restructureDraft($target, function (array $answers) use ($taken, $carry, $rowKey) {
                    foreach ($taken as $key => $row) {
                        if (! isset($answers[$key][$rowKey]) || ! self::rowsHaveValues([$answers[$key][$rowKey]])) {
                            $answers[$key][$rowKey] = $row;
                        }
                    }
                    foreach ($carry as $path => $flag) {
                        $answers['_meta']['carry'][$path] = $flag;
                    }

                    return $answers;
                });
                if ($rowModel) {
                    $exists = SubmissionRow::query()->where('submission_id', $target->id)->where('church_id', $church->id)->exists();
                    $exists ? $rowModel->delete() : $rowModel->update(['submission_id' => $target->id]);
                }
                $out[] = ['submission_id' => $target->id, 'how' => 'row'];
            } else {
                $rowModel?->delete();
            }
        }

        foreach (self::ensureRows($church, $from) as $id) {
            $out[] = ['submission_id' => $id, 'how' => 'row'];
        }

        return self::unique($out);
    }

    /**
     * A district moved to another zone from $from: its own drafts and its churches' own drafts take
     * the zone it has on each period's start.
     *
     * @return list<array{submission_id: int, how: string}>
     */
    public static function districtMoved(District $district, string $from): array
    {
        $periods = self::periodsFrom($from);
        if ($periods->isEmpty()) {
            return [];
        }
        $out = [];
        $drafts = Submission::query()->whereIn('subject_type', ['district', 'church'])->where('district_id', $district->id)
            ->where('status', 'draft')->whereIn('period_id', $periods->keys())->get();
        foreach ($drafts as $draft) {
            $zoneId = StructureTimeline::zoneOf($district->id, $periods[$draft->period_id]);
            if ($zoneId !== null && $zoneId !== (int) $draft->zone_id) {
                $draft->zone_id = $zoneId;
                $draft->save();
                $out[] = ['submission_id' => $draft->id, 'how' => 'subject'];
            }
        }

        return $out;
    }

    /**
     * A church leaves the lists from $from (retired): its row leaves the drafts of the district it was
     * in for each period starting on or after the date. Its own drafts stay.
     *
     * @param  list<array{0: ?string, 1: ?string, 2: int}>  $spans
     * @return list<array{submission_id: int, how: string}>
     */
    public static function churchLeaves(Church $church, array $spans, string $from, bool $dryRun = false): array
    {
        $periods = self::periodsFrom($from);
        $districts = array_values(array_unique(array_map(fn ($s) => $s[2], $spans)));
        if ($periods->isEmpty() || $districts === []) {
            return [];
        }
        $rowKey = 'church_'.$church->id;
        $out = [];
        $drafts = Submission::query()->where('subject_type', 'district')->whereIn('district_id', $districts)
            ->where('status', 'draft')->whereIn('period_id', $periods->keys())->with('formVersion')->orderBy('id')->get();
        foreach ($drafts as $draft) {
            if (self::parentOn($spans, $periods[$draft->period_id]) !== (int) $draft->district_id) {
                continue;
            }
            $keys = array_values(array_filter(self::rowSections($draft), fn ($key) => isset(($draft->answers ?? [])[$key][$rowKey])));
            if ($keys === []) {
                continue;
            }
            $out[] = ['submission_id' => $draft->id, 'how' => 'row'];
            if ($dryRun) {
                continue;
            }
            SubmissionService::restructureDraft($draft, fn (array $answers) => self::withoutRow($answers, $keys, $rowKey));
            SubmissionRow::query()->where('submission_id', $draft->id)->where('church_id', $church->id)->get()->each->delete();
        }

        return $out;
    }

    /**
     * The church's empty row in the drafts of every period starting on or after $from whose district
     * lists it (after a move in, a restore or a new church). Rows already there are kept.
     *
     * @return list<int> submission ids changed
     */
    public static function ensureRows(Church $church, string $from): array
    {
        if (self::$deferred !== null) {
            self::$deferred[$church->id] = min(self::$deferred[$church->id] ?? $from, $from);

            return [];
        }

        return self::addRows([$church->id => $from], collect([$church]));
    }

    /**
     * The rows collected during a batch, added at once: each open draft is rewritten at most once,
     * whatever the number of churches.
     *
     * @param  array<int, string>  $pending  church id => earliest date
     * @return list<int> submission ids changed
     */
    public static function ensureDeferredRows(array $pending): array
    {
        if ($pending === []) {
            return [];
        }

        return self::addRows($pending, Church::query()->whereIn('id', array_keys($pending))->get());
    }

    /**
     * Empty rows for the churches in the drafts of every period starting on or after each one's
     * date whose district lists it on the period's start; rows already there are kept.
     *
     * @param  array<int, string>  $from  church id => earliest date
     * @param  Collection<int, Church>  $churches
     * @return list<int> submission ids changed
     */
    private static function addRows(array $from, Collection $churches): array
    {
        $periods = self::periodsFrom(min($from));
        if ($periods->isEmpty() || $churches->isEmpty()) {
            return [];
        }
        $districts = [];
        foreach ($churches as $church) {
            foreach (StructureTimeline::churchSpans($church->id, $church->conference_id) as $span) {
                $districts[$span[2]] = true;
            }
        }
        $changed = [];
        $drafts = $districts === [] ? collect() : Submission::query()->where('subject_type', 'district')->whereIn('district_id', array_keys($districts))
            ->where('status', 'draft')->whereIn('period_id', $periods->keys())->with('formVersion')->orderBy('id')->get();
        foreach ($drafts as $draft) {
            $start = $periods[$draft->period_id];
            $definition = new Definition($draft->formVersion->definition);
            $sections = array_values(array_filter($definition->sections(), fn ($section) => in_array($section['layout'] ?? null, self::ROW_LAYOUTS, true)));
            $missing = [];
            foreach ($churches as $church) {
                if ($start < $from[$church->id]
                    || ! StructureTimeline::churchListed($church->id, $start, $church->conference_id)
                    || StructureTimeline::districtOf($church->id, $start, $church->conference_id) !== (int) $draft->district_id) {
                    continue;
                }
                foreach ($sections as $section) {
                    if (! isset(($draft->answers ?? [])[$section['key']]['church_'.$church->id])) {
                        $missing[] = [$section, $church];
                    }
                }
            }
            if ($missing === []) {
                continue;
            }
            SubmissionService::restructureDraft($draft, function (array $answers) use ($missing, $definition) {
                foreach ($missing as [$section, $church]) {
                    $answers[$section['key']]['church_'.$church->id] = SubmissionService::churchRowSkeleton($definition, $section, $church);
                }

                return $answers;
            });
            $changed[] = $draft->id;
        }

        return $changed;
    }

    /**
     * Drafts a church move would change, for the preview (nothing is written).
     *
     * @param  list<array{0: ?string, 1: ?string, 2: int}>  $spans
     * @return Collection<int, array{0: Submission, 1: string}>
     */
    public static function churchMovePlan(Church $church, array $spans, string $from): Collection
    {
        $periods = self::periodsFrom($from);
        $plan = collect();
        if ($periods->isEmpty()) {
            return $plan;
        }
        foreach (Submission::query()->where('subject_type', 'church')->where('church_id', $church->id)
            ->where('status', 'draft')->whereIn('period_id', $periods->keys())->get() as $draft) {
            $plan->push([$draft, 'subject']);
        }
        $rows = self::churchLeaves($church, $spans, $from, true);
        $found = Submission::query()->whereIn('id', array_column($rows, 'submission_id'))->get()->keyBy('id');
        foreach ($rows as $row) {
            $plan->push([$found->get($row['submission_id']), 'row']);
        }

        return $plan->filter(fn ($p) => $p[0] !== null)->values();
    }

    /** @return Collection<int, string> period id => start date, for periods starting on or after $from */
    public static function periodsFrom(string $from): Collection
    {
        return Period::query()->where('starts_on', '>=', $from)->get(['id', 'starts_on'])
            ->mapWithKeys(fn (Period $p) => [$p->id => $p->starts_on->toDateString()]);
    }

    /** A district draft started for a church that moved in with values (no prefilled user name). */
    private static function startDraft(Submission $old, int $districtId, string $start): Submission
    {
        $old->loadMissing(['form', 'formVersion']);
        $definition = new Definition($old->formVersion->definition);
        $subject = [
            'subject_type' => 'district', 'district_id' => $districtId, 'church_id' => null,
            'zone_id' => StructureTimeline::zoneOf($districtId, $start) ?? District::query()->whereKey($districtId)->value('zone_id'),
        ];
        $draft = Submission::query()->create([
            'conference_id' => $old->conference_id, 'form_id' => $old->form_id, 'form_version_id' => $old->form_version_id,
            'period_id' => $old->period_id, ...$subject, 'status' => 'draft',
            'answers' => SubmissionService::prefill(null, $old->form, $definition, $subject, $start),
        ]);
        SubmissionService::applyPrefillValues($draft, $definition, null);

        return $draft->refresh();
    }

    /** @return list<string> keys of the sections whose rows are churches */
    private static function rowSections(Submission $draft): array
    {
        $definition = new Definition($draft->formVersion->definition);

        return array_values(array_map(fn ($s) => $s['key'], array_filter($definition->sections(),
            fn ($s) => in_array($s['layout'] ?? null, self::ROW_LAYOUTS, true))));
    }

    private static function withoutRow(array $answers, array $sectionKeys, string $rowKey): array
    {
        foreach ($sectionKeys as $key) {
            unset($answers[$key][$rowKey]);
            foreach (array_keys($answers['_meta']['carry'] ?? []) as $path) {
                if (str_starts_with((string) $path, "{$key}.{$rowKey}.")) {
                    unset($answers['_meta']['carry'][$path]);
                }
            }
        }

        return $answers;
    }

    /** Any cell other than the row's own church id and name holds a value. */
    private static function rowsHaveValues(array $rows): bool
    {
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach ($row as $column => $value) {
                if (str_starts_with((string) $column, '_church_')) {
                    continue;
                }
                if (is_array($value) ? self::rowsHaveValues([$value]) : ($value !== null && $value !== '')) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param list<array{0: ?string, 1: ?string, 2: int}> $spans */
    private static function parentOn(array $spans, string $on): ?int
    {
        foreach ($spans as [$f, $t, $parent]) {
            if (($f === null || $f <= $on) && ($t === null || $on < $t)) {
                return $parent;
            }
        }

        return null;
    }

    /** @param list<array{submission_id: int, how: string}> $rows */
    private static function unique(array $rows): array
    {
        $seen = [];
        foreach ($rows as $row) {
            $seen[$row['submission_id'].':'.$row['how']] = $row;
        }

        return array_values($seen);
    }
}
