<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\AuditedPeriod;
use App\Models\Church;
use App\Models\Department;
use App\Models\Form;
use App\Models\Period;
use App\Models\PeriodWaiver;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\User;
use App\Services\Treasury\GiverRows;
use App\Support\ConferenceClock;
use App\Support\ReportingStart;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The caller's My Forms list (L173, L194), shared by `GET /my/forms` and the profile's "reports due"
 * tile. For every form and subject level the caller fills: the current period of the form's cycle
 * and every earlier one that ended in the last 12 months whose report is not sent (with a draft or
 * none), so the report that may be sent once a period ends is never hidden. A period with no report
 * is owed only when it ended on or after the start of the caller's posting for that subject and the
 * form's first version applies from. With $includePast the current period and the 4 before it,
 * whatever their status.
 *
 * Read-only and batched: forms, periods, reports, waivers and the send-gate inputs are each read once
 * for the whole list (no query per form or period). Call it inside User::withPostingMemo().
 */
final class MyFormsList
{
    /** Earlier periods `include_past` shows besides the current one (L173: "4 periods back"). */
    public const PERIODS_BACK = 4;

    /** L194: the default list shows the unsent periods that ended within this many months. */
    public const OWED_MONTHS = 12;

    /**
     * How far back a cycle's periods are read: the current one, PERIODS_BACK more (include_past),
     * and every period that ended within OWED_MONTHS (a period's start is up to its length earlier).
     */
    private const LOOKBACK_MONTHS = ['weekly' => 13, 'monthly' => 13, 'quarterly' => 16, 'biannual' => 31, 'annual' => 61];

    /** Monthly forms the send gates wait for, by key, with their versions' shapes. */
    private Collection $monthlyForms;

    /** Monthly periods around today (the send gates' months), read with the list's periods. */
    private Collection $months;

    /** "form_id|period_id|district_id" of the monthly reports sent or waived (the send gates' inputs). */
    private array $done = [];

    /** L346: the churches of the caller's current church postings, by name, read once (null until read). */
    private ?Collection $postedChurches = null;

    /** By church id: the name of every church subject listed (L346), read with the treasury starts. */
    private array $churchNames = [];

    private function __construct(private readonly User $user, private readonly string $today)
    {
        $this->monthlyForms = collect();
        $this->months = collect();
    }

    /**
     * @return list<array<string, mixed>> one row per form and period, with the internal keys
     *                                    `_form`, `_period` and `_submission` for callers that need the models
     */
    public static function items(User $user, bool $includePast = false, bool $withGate = true): array
    {
        return (new self($user, ConferenceClock::today($user->conference_id)))->build($includePast, $withGate);
    }

    /** @return list<array<string, mixed>> */
    private function build(bool $includePast, bool $withGate): array
    {
        // One entry per form and subject level the caller fills: a form whose subject changed (D65,
        // L118) lists each period under the level of the version governing it. Readable forms
        // (L145): a retired form still lists a report already started, so it can be finished.
        $forms = Form::withVersionShapes(Form::query()->readable()
            ->whereNotNull('current_version_id')->with('department')->get());
        $entries = [];
        foreach ($forms as $form) {
            foreach ($form->subjectLevels() as $level) {
                if (! ReportScope::canFill($this->user, $form, $level)) {
                    continue;
                }
                // L346: a person posted to several churches fills a treasury form for each of them.
                foreach ($this->fannedChurchIds($form, $level) ?? [null] as $churchId) {
                    try {
                        $entries[] = [$form, SubmissionService::subjectFor($this->user, $form, $level, $churchId), $level];
                    } catch (AppException) {
                        continue; // canFill passed but no subject: nothing to report on
                    }
                }
            }
        }
        if ($entries === []) {
            return [];
        }

        $cycles = collect($entries)->flatMap(fn ($e) => $this->cyclesOf($e[0]))->push('quarterly')->unique()->values();
        $gated = $withGate && collect($entries)->contains(fn ($e) => $e[1]['subject_type'] === 'district' && $e[1]['district_id']);
        $periods = $this->startedPeriods($cycles, $gated);
        $quarterEnds = $periods->get('quarterly', collect())->map(fn (Period $p) => $p->ends_on->toDateString())->flip();

        $owedFrom = CarbonImmutable::parse($this->today)->subMonths(self::OWED_MONTHS)->toDateString();
        $wanted = [];
        foreach ($entries as [$form, $subject, $level]) {
            $current = [];
            $list = collect();
            foreach ($this->cyclesOf($form) as $cycle) {
                $ofCycle = $periods->get($cycle, collect())->values();
                // include_past: the current period and the 4 before it; else the current one and
                // every one that ended within the last 12 months (L194). A treasury form's weeks keep
                // to the 4 before the current one (L316.1.4).
                $ofCycle = $includePast || $form->filler === 'treasury' ? $ofCycle->take(self::PERIODS_BACK + 1)->values()
                    : $ofCycle->filter(fn (Period $p, int $i) => $i === 0 || $p->ends_on->toDateString() >= $owedFrom)->values();
                if ($ofCycle->isEmpty()) {
                    continue;
                }
                $current[$ofCycle->first()->id] = true;
                // Another cycle of the form's versions (D70: church_monthly turns quarterly) counts
                // only where a version of that cycle governs the period.
                $list = $list->merge($ofCycle->filter(fn (Period $p) => $form->subjectLevelFor($p) === $level
                    && ($cycle === $form->cycle || $form->appliesToPeriod($p))));
            }
            if ($list->isNotEmpty()) {
                $wanted[] = [$form, $subject, $list->sortByDesc(fn (Period $p) => $p->starts_on->toDateString())->values(), $current, $this->postingStart($subject)];
            }
        }
        if ($wanted === []) {
            return [];
        }

        // The send gates' inputs (D33): the monthly reports each district's quarters wait for are read
        // with the list's own reports and waivers, in the same two queries.
        [$gateForms, $gateDistricts] = $withGate ? $this->gateNeeds($wanted, $forms) : [collect(), []];
        $gateMonths = $this->months->pluck('id');
        $withGateRows = $gateForms->isNotEmpty() && $gateDistricts !== [] && $gateMonths->isNotEmpty();

        // By subject key: a report keeps the zone (and district) it was started under, so a district
        // that moved zone still finds its report of a period that started before the move (L17).
        $byPair = fn (Collection $rows) => $rows->keyBy(fn ($r) => $r->form_id.'|'.$r->period_id.'|'.$r->subject_key);
        $pairs = function ($query, bool $waiver) use ($wanted, $withGateRows, $gateForms, $gateDistricts, $gateMonths) {
            $query->where(function ($q) use ($wanted, $withGateRows, $gateForms, $gateDistricts, $gateMonths, $waiver) {
                foreach ($wanted as [$form, $subject, $list]) {
                    $q->orWhere(fn ($s) => $s->where('form_id', $form->id)
                        ->where('subject_key', SubmissionService::subjectKeyOf($subject))
                        ->whereIn('period_id', $list->pluck('id')));
                }
                if ($withGateRows) {
                    // SubmissionService::missingMonthlyMonthsFor's rule: a district's sent report, or its waiver.
                    $q->orWhere(fn ($g) => $g->whereIn('form_id', $gateForms->pluck('id'))->whereIn('period_id', $gateMonths)
                        ->whereIn('district_id', $gateDistricts)->when($waiver, fn ($w) => $w->where('subject_type', 'district')));
                }
            });
        };
        $rows = Submission::query()->tap(fn ($q) => $pairs($q, false))->get();
        $waiverRows = $includePast && ! $withGateRows ? collect()
            : PeriodWaiver::query()->tap(fn ($q) => $pairs($q, true))->get(['form_id', 'period_id', 'subject_key', 'subject_type', 'district_id']);
        if ($withGateRows) {
            $gateIds = $gateForms->pluck('id')->flip();
            foreach ($rows as $row) {
                if ($row->status === 'submitted' && isset($gateIds[$row->form_id]) && $row->district_id) {
                    $this->done[$row->form_id.'|'.$row->period_id.'|'.$row->district_id] = true;
                }
            }
            foreach ($waiverRows as $row) {
                if ($row->subject_type === 'district' && isset($gateIds[$row->form_id]) && $row->district_id) {
                    $this->done[$row->form_id.'|'.$row->period_id.'|'.$row->district_id] = true;
                }
            }
        }
        $submissions = $byPair($rows);
        $waivers = $includePast ? collect() : $byPair($waiverRows);
        $periodById = $periods->flatten(1)->keyBy('id');
        // The report's period is the list's own (no query per report).
        $submissions->each(fn (Submission $s) => $periodById->has($s->period_id) ? $s->setRelation('period', $periodById->get($s->period_id)) : null);

        $items = [];
        $startsOn = ReportingStart::on((int) $this->user->conference_id);
        // L316.1.4: a church's treasury reports are owed from its treasury start (B21: started ones are listed).
        $liveFrom = $this->treasuryStarts($wanted);
        // L319.2: the audited periods of those churches (a closed period owes nothing).
        $marks = $this->auditedMarks($wanted);
        foreach ($wanted as [$form, $subject, $list, $current, $postedOn]) {
            $key = SubmissionService::subjectKeyOf($subject);
            // L194: the day the form's first version applies from; L201: null when a version with no
            // `applies_from` has always applied (L215.4: the model's rule). A form never published owes nothing earlier.
            $firstApplies = $form->firstAppliesOn();
            $neverPublished = $form->versions->whereNotNull('published_at')->isEmpty();
            // L194, L215.2: the later of the caller's posting start and the conference's reporting start.
            $bound = collect([$postedOn, $startsOn,
                $form->filler === 'treasury' && $subject['subject_type'] === 'church' ? ($liveFrom[(int) $subject['church_id']] ?? null) : null,
            ])->filter()->max();
            $churchMarks = $form->filler === 'treasury' && $subject['subject_type'] === 'church'
                ? $marks->get((int) $subject['church_id'], collect()) : collect();
            foreach ($list as $period) {
                $pair = $form->id.'|'.$period->id.'|'.$key;
                $submission = $submissions->get($pair);
                $isCurrent = isset($current[$period->id]);
                $day = $churchMarks->isEmpty() ? null : GiverRows::sabbathOf($period);
                $closed = $day !== null && $churchMarks->contains(fn (AuditedPeriod $m) => $m->starts_on->toDateString() <= $day && $m->ends_on->toDateString() >= $day);
                if ($closed && ! $submission) {
                    continue;
                }
                // Nothing new can start for a subject not listed on the period's start (L83), nor for
                // a period the form is retired for (L145).
                if (! $submission && (! $form->isOpenFor($period)
                    || ! SubmissionService::subjectListed($subject, $period->starts_on->toDateString(), (int) $this->user->conference_id))) {
                    continue;
                }
                if (! $includePast && ! $isCurrent) {
                    // An earlier period stays only while its report is not sent (L173) and is not
                    // waived (D64). With no report it is owed only when it ended on or after the
                    // form's first version applies, the caller's posting started (L194) and
                    // reporting started (L215.2).
                    if ($submission?->status === 'submitted' || $waivers->has($pair)) {
                        continue;
                    }
                    $endsOn = $period->ends_on->toDateString();
                    if (! $submission && ($neverPublished || ($firstApplies !== null && $endsOn < $firstApplies) || ($bound !== null && $endsOn < $bound))) {
                        continue;
                    }
                }
                $items[] = $this->item($form, $period, $subject, $submission, $quarterEnds, $withGate) + ['closed' => $closed ? 'period_audited' : null,
                    // Final finish 9: the list holds only what the caller fills, so the save's rule is the status and the mark.
                    'can' => ['fill' => ! $closed && ($submission === null || in_array($submission->status, ['draft', 'returned'], true))]];
            }
        }

        return $items;
    }

    /**
     * L346: the churches a church-level form is listed for one by one, in name order: a treasury
     * form's subjects are the caller's church postings (SubmissionService::subjectFor), so a person
     * posted to two or more churches fills it for each. Null when the form is not filled through
     * church postings or the caller holds one (or none): the one subject of subjectFor's default
     * then, unchanged. Access by district, zone or conference never fans out. The churches are read
     * once for the list with their districts and handed to subjectFor's memo (no query per church).
     *
     * @return list<int>|null
     */
    private function fannedChurchIds(Form $form, string $level): ?array
    {
        if ($level !== 'church' || $form->filler !== 'treasury') {
            return null;
        }
        $posted = $this->user->currentChurchIds();
        if ($posted->count() < 2) {
            return null;
        }
        if ($this->postedChurches === null) {
            // subjectFor's own read (the tenant scope, live churches), for all of them at once.
            $this->postedChurches = Church::query()->with('district')->whereIn('id', $posted->all())
                ->orderBy('name')->orderBy('id')->get();
            foreach ($this->postedChurches as $church) {
                $this->user->rememberPosting('church:'.$church->id, fn () => $church);
            }
        }

        return $this->postedChurches->map(fn (Church $c) => (int) $c->id)->values()->all();
    }

    /**
     * L319.2: the audited periods of the churches a treasury form is listed for, by church id (one query).
     *
     * @param  list<array{0: Form, 1: array<string, mixed>}>  $wanted
     * @return Collection<int, Collection<int, AuditedPeriod>>
     */
    private function auditedMarks(array $wanted): Collection
    {
        $ids = collect($wanted)->filter(fn ($w) => $w[0]->filler === 'treasury' && $w[1]['subject_type'] === 'church' && ! empty($w[1]['church_id']))
            ->map(fn ($w) => (int) $w[1]['church_id'])->unique()->values()->all();

        return $ids === [] ? collect() : AuditedPeriod::query()->whereIn('church_id', $ids)
            ->get(['id', 'church_id', 'starts_on', 'ends_on'])->groupBy(fn (AuditedPeriod $m) => (int) $m->church_id);
    }

    /**
     * L316.1.4: `treasury_live_from` of the churches a treasury form is listed for, by church id
     * (a church without the date has no entry). The same query reads the name of every church
     * subject into $this->churchNames (L346: `subject.name`), so the list makes one church query.
     *
     * @param  list<array{0: Form, 1: array<string, mixed>}>  $wanted
     * @return array<int, string>
     */
    private function treasuryStarts(array $wanted): array
    {
        $ids = collect($wanted)->filter(fn ($w) => $w[1]['subject_type'] === 'church' && ! empty($w[1]['church_id']))
            ->map(fn ($w) => (int) $w[1]['church_id'])->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        $churches = Church::query()->withTrashed()->whereIn('id', $ids)->get(['id', 'name', 'treasury_live_from']);
        $this->churchNames = $churches->mapWithKeys(fn (Church $c) => [(int) $c->id => (string) $c->name])->all();

        // Only a treasury form's subjects take the bound (the caller checks the form's filler).
        return $churches->filter(fn (Church $c) => $c->treasury_live_from !== null)
            ->mapWithKeys(fn (Church $c) => [(int) $c->id => $c->treasury_live_from->toDateString()])->all();
    }

    /**
     * L194: the start of the caller's current posting that gives them this subject (the earliest
     * when several do): a church's treasurer posting or the district's pastorate for a church, the
     * district's pastorate for a district, the zone's leadership for a zone. Null when a posting
     * has no start or none gives the subject (a delegation): no bound then.
     */
    private function postingStart(array $subject): ?string
    {
        $pastorate = fn (Posting $p) => $p->post_type === Posting::TYPE_DISTRICT
            && in_array($p->position, Posting::PASTOR_POSITIONS, true) && (int) $p->district_id === (int) $subject['district_id'];
        $gives = match ($subject['subject_type']) {
            'church' => fn (Posting $p) => ($p->post_type === Posting::TYPE_CHURCH && (int) $p->church_id === (int) $subject['church_id']) || $pastorate($p),
            'zone' => fn (Posting $p) => $p->post_type === Posting::TYPE_ZONE && (int) $p->zone_id === (int) $subject['zone_id'],
            default => $pastorate,
        };
        $postings = $this->user->currentPostingList()->filter($gives);
        if ($postings->isEmpty() || $postings->contains(fn (Posting $p) => $p->starts_on === null)) {
            return null;
        }

        return $postings->map(fn (Posting $p) => $p->starts_on->toDateString())->min();
    }

    /** @return list<string> the cycles of the form: its row's, then its published versions' */
    private function cyclesOf(Form $form): array
    {
        return collect([$form->cycle])
            ->merge($form->versions->whereNotNull('published_at')->pluck('cycle'))
            ->filter()->unique()->values()->all();
    }

    /**
     * The started periods of the cycles (newest first, by cycle), read in one query; each cycle is
     * read back only as far as its current period and PERIODS_BACK more need. With $gated the same
     * query reads the monthly periods the send gates look at (every month of the listed quarters,
     * the current quarter's later months included) into $this->months.
     *
     * @return Collection<string, Collection<int, Period>>
     */
    private function startedPeriods(Collection $cycles, bool $gated): Collection
    {
        $today = CarbonImmutable::parse($this->today);
        $monthsFrom = $today->subMonths(self::LOOKBACK_MONTHS['quarterly'] + 3)->toDateString();
        $monthsTo = $today->addMonths(3)->toDateString();

        $all = Period::query()
            ->where(function ($q) use ($cycles, $today, $gated, $monthsFrom, $monthsTo) {
                foreach ($cycles as $cycle) {
                    $q->orWhere(fn ($c) => $c->where('cycle', $cycle)->where('starts_on', '<=', $this->today)
                        ->where('starts_on', '>=', $today->subMonths(self::LOOKBACK_MONTHS[$cycle] ?? 61)->toDateString()));
                }
                if ($gated) {
                    $q->orWhere(fn ($m) => $m->where('cycle', 'monthly')->whereBetween('starts_on', [$monthsFrom, $monthsTo]));
                }
            })
            ->orderByDesc('year')->orderByDesc('number')
            ->get();
        if ($gated) {
            $this->months = $all->filter(fn (Period $p) => $p->cycle === 'monthly'
                && $p->starts_on->toDateString() >= $monthsFrom && $p->starts_on->toDateString() <= $monthsTo)->values();
        }

        return $all->filter(fn (Period $p) => $cycles->contains($p->cycle) && $p->starts_on->toDateString() <= $this->today
            && $p->starts_on->toDateString() >= $today->subMonths(self::LOOKBACK_MONTHS[$p->cycle] ?? 61)->toDateString())
            ->groupBy('cycle');
    }

    /**
     * The monthly forms the listed district quarters' send gates wait for (D33) and those districts.
     * The forms come from the list's own forms; only a key outside them is read.
     *
     * @return array{0: Collection<int, Form>, 1: list<int>}
     */
    private function gateNeeds(array $wanted, Collection $forms): array
    {
        $keys = [];
        $districts = [];
        foreach ($wanted as [$form, $subject, $list]) {
            if ($subject['subject_type'] !== 'district' || ! $subject['district_id']) {
                continue;
            }
            foreach ($list as $period) {
                $gate = (string) ReportingRules::value($form, $period, 'send_gate');
                if ($period->cycle === 'quarterly' && in_array($gate, ['after_monthlies', 'after_period_end_and_monthlies'], true)) {
                    foreach ((array) ReportingRules::value($form, $period, 'send_gate_monthly_forms') as $key) {
                        if (is_string($key) && $key !== $form->key) {
                            $keys[$key] = true;
                        }
                    }
                    $districts[(int) $subject['district_id']] = true;
                }
            }
        }
        if ($keys === []) {
            return [collect(), []];
        }
        $known = $forms->whereIn('key', array_keys($keys));
        $other = array_diff(array_keys($keys), $known->pluck('key')->all());
        // A base collection: an Eloquent collection's only() picks by id, not by these keys.
        $this->monthlyForms = $known->concat($other === [] ? [] : Form::withVersionShapes(Form::query()->whereIn('key', $other)->get()))
            ->keyBy('key')->toBase();

        return [$this->monthlyForms->values(), array_keys($districts)];
    }

    /** @return array<string, mixed> */
    private function item(Form $form, Period $period, array $subject, ?Submission $submission, Collection $quarterEnds, bool $withGate): array
    {
        $submission?->setRelation('form', $form);
        $status = ReportScope::displayStatus($submission);
        $dueOn = $form->dueOn($period);
        $gate = $withGate ? $this->gate($form, $period, $subject, $submission) : ['open' => false, 'opens_on' => null];

        return [
            'form' => [
                'key' => $form->key,
                'title' => $form->name,
                'display_name' => $form->displayName(), // L213.1: the listing name
                'cycle' => $form->cycle,
                'goes_to' => $form->department?->name ?? 'Officers',
            ],
            'department' => self::departmentOf($form->department),
            // L185: the app lists zone-level reports only in the zone view. L346: a church subject
            // names its church, so the cards of a treasurer of several churches can be told apart.
            'subject' => [
                'type' => $subject['subject_type'],
                'id' => match ($subject['subject_type']) {
                    'church' => $subject['church_id'],
                    'zone' => $subject['zone_id'],
                    default => $subject['district_id'],
                },
            ] + ($subject['subject_type'] === 'church' ? ['name' => $this->churchNames[(int) $subject['church_id']] ?? null] : []),
            'period' => [
                'id' => $period->id,
                'label' => $period->label,
                'due_on' => $dueOn->toDateString(),
                'ends_on' => $period->ends_on->toDateString(),
                'cycle' => $period->cycle,
            ],
            'submission_id' => $submission?->id,
            // L220.2: the offline store skips a copy it already holds at this version.
            'answers_version' => $submission !== null ? (int) $submission->answers_version : null,
            'display_status' => $status,
            'completeness_pct' => (float) ($submission?->completeness_pct ?? 0),
            'submitted_at' => $submission?->submitted_at?->toIso8601String(),
            'is_late' => (bool) ($submission?->is_late ?? false),
            'days_left' => self::daysBetween($this->today, $dueOn->toDateString()),
            'send_open' => $gate['open'],
            'send_opens_on' => $gate['opens_on'],
            'quarter_end' => in_array($period->cycle, ['monthly', 'quarterly'], true)
                && $quarterEnds->has($period->ends_on->toDateString()),
            '_form' => $form,
            '_period' => $period,
            '_submission' => $submission,
        ];
    }

    /** A department `{key, name}`; null for an officer's office or no unit (shown under "Officers"). */
    public static function departmentOf(?Department $unit): ?array
    {
        return $unit !== null && ! $unit->isOffice() ? ['key' => $unit->key, 'name' => $unit->name] : null;
    }

    /** Whole calendar days from $from to $to (both `Y-m-d`); negative when $to is earlier. */
    public static function daysBetween(string $from, string $to): int
    {
        return intdiv(CarbonImmutable::parse($to, 'UTC')->getTimestamp() - CarbonImmutable::parse($from, 'UTC')->getTimestamp(), 86400);
    }

    /**
     * May the report be sent today under the period's send gate (D33)? The same rule as SendGate,
     * with the missing monthlies read once per district and set of monthly forms.
     *
     * @return array{open: bool, opens_on: ?string}
     */
    private function gate(Form $form, Period $period, array $subject, ?Submission $submission): array
    {
        if ($submission?->status === 'submitted') {
            return ['open' => false, 'opens_on' => null];
        }
        $gate = (string) ReportingRules::value($form, $period, 'send_gate');
        $open = true;
        $opensOn = null;
        if (in_array($gate, ['after_period_end', 'after_period_end_and_monthlies'], true)
            && $period->ends_on->toDateString() >= $this->today) {
            $open = false;
            $opensOn = CarbonImmutable::parse($period->ends_on->toDateString())->addDay()->toDateString();
        }
        if (in_array($gate, ['after_monthlies', 'after_period_end_and_monthlies'], true)) {
            $keys = (array) ReportingRules::value($form, $period, 'send_gate_monthly_forms');
            if ($period->cycle === 'quarterly' && $subject['subject_type'] === 'district' && $subject['district_id']
                && ! in_array($form->key, $keys, true)
                && $this->missingMonthlies((int) $subject['district_id'], $period, $keys) !== []) {
                $open = false;
                $opensOn = null;
            }
        }

        return ['open' => $open, 'opens_on' => $open ? null : $opensOn];
    }

    /**
     * The quarter's months whose monthly report (one of $keys) is neither sent nor waived for the
     * district: SubmissionService::missingMonthlyMonthsFor's rule, from the inputs read with the list.
     *
     * @param  list<string>  $keys
     * @return list<array{month: int, label: string, period_id: int}>
     */
    private function missingMonthlies(int $districtId, Period $quarter, array $keys): array
    {
        $firstMonth = ($quarter->number - 1) * 3 + 1;
        $missing = [];
        foreach ($this->monthlyForms->only(array_values(array_filter($keys, 'is_string'))) as $monthlyForm) {
            $gridLive = $monthlyForm->versions->whereNotNull('published_at')->min('published_at');
            if (! $gridLive || $quarter->starts_on->lt(CarbonImmutable::parse($gridLive)->startOfDay())) {
                continue;
            }
            foreach (range($firstMonth, $firstMonth + 2) as $m) {
                $p = $this->months->first(fn (Period $x) => (int) $x->year === (int) $quarter->year && (int) $x->number === $m);
                // L215.2: a month before reporting started is not missing.
                if (! $p || ! $monthlyForm->appliesToPeriod($p) || isset($missing[$m]) || ! ReportingStart::expects($p)) {
                    continue;
                }
                if (! isset($this->done[$monthlyForm->id.'|'.$p->id.'|'.$districtId])) {
                    $missing[$m] = ['month' => $m, 'label' => CarbonImmutable::create()->month($m)->format('F'), 'period_id' => $p->id];
                }
            }
        }
        ksort($missing);

        return array_values($missing);
    }
}
