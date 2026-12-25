<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Forms\Checks;
use App\Forms\Definition;
use App\Forms\LabelTokens;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\District;
use App\Models\Form;
use App\Models\Period;
use App\Models\PeriodWaiver;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionRow;
use App\Models\Zone;
use App\Services\AuditLogger;
use App\Services\RecipientResolver;
use App\Services\ReportingRules;
use App\Services\ReportScope;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionService;
use App\Support\ConferenceClock;
use App\Support\Settings\FigureSources;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * District-first reporting (the "{Zone} · {District}" page and per-church entry):
 * the month strip, the church grid, per-church row editing, the quarterly tab
 * and month waivers.
 */
class DistrictReportsController extends Controller
{
    /** Header, month strip and tab counts for the district page. */
    public function overview(Request $request, District $district): JsonResponse
    {
        $form = $this->monthlyForm();
        [$year, $month] = $this->monthParam($request);
        $period = $this->monthPeriod($year, $month);
        $this->canSeeDistrict($request, $district, $form, $period);
        $submission = $period ? $this->submissionFor($form, $period, $district) : null;

        $churches = $this->activeChurches($district, $period);
        $filled = $submission
            ? SubmissionRow::query()->where('submission_id', $submission->id)->where('status', 'filled')
                ->whereIn('church_id', $churches->pluck('id'))->count()
            : 0;

        $pastors = Posting::query()->activePastorate()->where('district_id', $district->id)
            ->with('user:id,name')->get()
            ->map(fn ($p) => ['name' => $p->user?->name, 'position' => $p->position])->values();

        $today = ConferenceClock::now()->startOfDay();
        $openMonth = min(12, max(1, (int) $today->month));
        $openYear = (int) $today->year;

        // One chip per month of the year up to the open month, plus the quarter chip.
        $months = [];
        $periods = Period::query()
            ->where('cycle', 'monthly')->where('year', $year)->orderBy('number')->get()->keyBy('number');
        $waivers = PeriodWaiver::query()->where('subject_type', 'district')
            ->where('district_id', $district->id)->where('form_id', $form->id)
            ->whereIn('period_id', $periods->pluck('id'))->get()->keyBy('period_id');
        $subs = Submission::query()
            ->where('form_id', $form->id)->where('district_id', $district->id)
            ->whereIn('period_id', $periods->pluck('id'))->get()->keyBy('period_id');

        foreach (range(1, $year === $openYear ? $openMonth : 12) as $m) {
            $p = $periods->get($m);
            $sub = $p ? $subs->get($p->id) : null;
            $waived = $p ? $waivers->has($p->id) : false;
            $months[] = [
                'month' => $m,
                'label' => Carbon::create()->month($m)->format('M'),
                'period_id' => $p?->id,
                'status' => $waived ? 'waived' : ReportScope::displayStatus($sub),
                'submitted_at' => $sub?->submitted_at?->toIso8601String(),
                'is_late' => (bool) ($sub?->is_late ?? false),
                'due_on' => $p ? $form->dueOn($p)->toDateString() : null,
            ];
        }

        // The quarter containing the selected month: x of y quarterly forms in.
        $quarterNumber = intdiv($month - 1, 3) + 1;
        $quarter = $this->quarterData($request, $district, $year, $quarterNumber);

        $dueOn = $period ? $form->dueOn($period) : null;

        return response()->json([
            'zone' => ['id' => $district->zone_id, 'name' => $district->zone?->name],
            'district' => ['id' => $district->id, 'name' => $district->name],
            'pastors' => $pastors,
            'church_count' => $churches->count(),
            'month' => ['year' => $year, 'number' => $month, 'label' => Carbon::create($year, $month)->format('F Y')],
            'submission' => $submission ? [
                'id' => $submission->id,
                'status' => $submission->status,
                'display_status' => ReportScope::displayStatus($submission),
                'completeness_pct' => (float) $submission->completeness_pct,
            ] : null,
            'filled_churches' => $filled,
            'due_on' => $dueOn?->toDateString(),
            'days_left' => $dueOn ? max(0, $today->diffInDays($dueOn, false)) : null,
            'waived' => $period ? $waivers->has($period->id) : false,
            'months' => $months,
            'quarter' => ['number' => $quarterNumber, 'year' => $year, 'label' => "Q{$quarterNumber} {$year}", 'submitted' => $quarter['submitted'], 'total' => $quarter['total']],
            'can_fill' => $this->canFillDistrict($request, $district, $form),
            'can_waive' => $this->canWaive($request, $form),
            'can_remind' => $request->user()->hasPermissionTo('reminders.send'),
        ]);
    }

    /** The Churches tab: one row per active church with row status and totals. */
    public function churchGrid(Request $request, District $district): JsonResponse
    {
        $form = $this->monthlyForm();
        [$year, $month] = $this->monthParam($request);
        $period = $this->monthPeriod($year, $month);
        $this->canSeeDistrict($request, $district, $form, $period);
        abort_unless($period, 404, 'No monthly period exists for that month.');

        $submission = $this->submissionFor($form, $period, $district);
        $version = $submission?->formVersion ?? $form->versionForPeriod($period) ?? $form->currentVersion;
        $definition = $version ? new Definition($version->definition) : null;
        $section = $definition ? collect($definition->sections())->firstWhere('layout', 'church_table') : null;
        $rows = $submission ? SubmissionRow::query()
            ->where('submission_id', $submission->id)->get()->keyBy('church_id') : collect();
        $answers = $submission?->answers ?? [];

        $list = $this->activeChurches($district, $period)->map(function (Church $church) use ($section, $answers, $rows) {
            $answerRow = $section ? ($answers[$section['key']]['church_'.$church->id] ?? []) : [];
            $row = $rows->get($church->id);

            return [
                'church_id' => $church->id,
                'name' => $church->name,
                'type' => $church->type,
                'members' => $answerRow['memberships'] ?? null,
                'tithe_ytd' => $answerRow['tithe_ytd'] ?? null,
                'baptisms_ytd' => $answerRow['baptisms_ytd'] ?? null,
                'status' => $row?->status ?? 'not_started',
                'completeness_pct' => (float) ($row?->completeness_pct ?? 0),
            ];
        })->values();

        // Totals row sums only the churches already marked filled — it says so.
        $filledRows = $list->where('status', 'filled');
        $totals = [
            'members' => $filledRows->sum(fn ($r) => (float) ($r['members'] ?? 0)),
            'tithe_ytd' => $filledRows->sum(fn ($r) => (float) ($r['tithe_ytd'] ?? 0)),
            'baptisms_ytd' => $filledRows->sum(fn ($r) => (float) ($r['baptisms_ytd'] ?? 0)),
            'filled_count' => $filledRows->count(),
            'church_count' => $list->count(),
        ];

        return response()->json([
            'submission' => $submission ? [
                'id' => $submission->id,
                'status' => $submission->status,
                'display_status' => ReportScope::displayStatus($submission),
                'submitted_at' => $submission->submitted_at?->toIso8601String(),
                'is_late' => (bool) $submission->is_late,
            ] : null,
            'columns' => $section ? LabelTokens::apply(['columns' => $definition->columnsOf($section)], $period)['columns'] : [],
            'churches' => $list,
            'totals' => $totals,
            'can_fill' => $this->canFillDistrict($request, $district, $form),
        ]);
    }

    /** One church's row: values, last-month values, computed deltas, row status. */
    public function churchMonthly(Request $request, District $district, Church $church): JsonResponse
    {
        $form = $this->monthlyForm();
        [$year, $month] = $this->monthParam($request);
        $period = $this->monthPeriod($year, $month);
        $this->canSeeDistrict($request, $district, $form, $period);
        abort_unless($period, 404, 'No monthly period exists for that month.');
        abort_unless($this->churchInDistrict($church, $district, $period), 404);

        $submission = $this->submissionFor($form, $period, $district)
            ?? ($this->canFillDistrict($request, $district, $form)
                ? SubmissionService::draft($request->user(), $form, $period)
                : null);
        abort_unless($submission, 403);

        $definition = new Definition($submission->formVersion->definition);
        $section = collect($definition->sections())->firstWhere('layout', 'church_table');
        $rowKey = 'church_'.$church->id;
        $row = ($submission->answers ?? [])[$section['key']][$rowKey] ?? [];

        // Previous same-year month for the running-total helpers.
        [, , , , $extras] = SubmissionService::contextData($submission);
        $prevRow = $extras['prev_year_answers'][$section['key']][$rowKey] ?? [];
        $rowModel = SubmissionRow::query()
            ->where('submission_id', $submission->id)->where('church_id', $church->id)->first();

        $churches = $this->activeChurches($district, $period)->values();
        $pos = $churches->search(fn ($c) => $c->id === $church->id);
        $next = $churches->get($pos === false ? 0 : $pos + 1);

        $columns = collect($definition->columnsOf($section))->map(function ($col) use ($row, $prevRow) {
            $current = $row[$col['key']] ?? null;
            $previous = $prevRow[$col['key']] ?? null;
            $running = ! empty($col['running_total']);

            return $col + [
                'value' => $current,
                'prev_value' => $previous,
                'delta' => $running && is_numeric($current) ? $current - (is_numeric($previous) ? $previous : 0) : null,
            ];
        })->values();

        return response()->json([
            'submission' => ['id' => $submission->id, 'status' => $submission->status, 'answers_version' => $submission->answers_version],
            'church' => ['id' => $church->id, 'name' => $church->name, 'type' => $church->type],
            'position' => ['index' => $pos === false ? 0 : $pos + 1, 'total' => $churches->count()],
            'next_church' => $next ? ['id' => $next->id, 'name' => $next->name] : null,
            'columns' => LabelTokens::apply(['columns' => $columns->all()], $period)['columns'],
            'column_groups' => $section['column_groups'] ?? [],
            'row_status' => $rowModel?->status ?? 'not_started',
            'completeness_pct' => (float) ($rowModel?->completeness_pct ?? 0),
            'period' => ['id' => $period->id, 'label' => $period->label, 'due_on' => $form->dueOn($period)->toDateString()],
            'can_fill' => $this->canFillDistrict($request, $district, $form) && $submission->status !== 'submitted',
        ]);
    }

    /**
     * Per-church autosave + "mark filled". Body: { values: {col: v}, mark_filled?: bool }
     * Values land as changed_paths on the shared district draft; the row's status
     * is recomputed afterwards so two authors can work different churches.
     */
    public function patchChurchMonthly(Request $request, District $district, Church $church): JsonResponse
    {
        $form = $this->monthlyForm();
        $this->canFillDistrict($request, $district, $form) ?: abort(403);

        $input = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'values' => ['required', 'array'],
            'mark_filled' => ['nullable', 'boolean'],
        ]);
        [$year, $month] = array_map('intval', explode('-', $input['month']));
        $period = $this->monthPeriod($year, $month);
        abort_unless($period, 404, 'No monthly period exists for that month.');
        abort_unless($this->churchInDistrict($church, $district, $period), 404);

        $submission = SubmissionService::draft($request->user(), $form, $period);
        abort_if($submission->status === 'submitted', 422, 'A submitted report cannot be edited.');
        abort_unless((int) $submission->district_id === (int) $district->id, 403);

        $definition = new Definition($submission->formVersion->definition);
        $section = collect($definition->sections())->firstWhere('layout', 'church_table');
        $allowed = collect($definition->columnsOf($section))
            ->reject(fn ($c) => ! empty($c['read_only']) || ! empty($c['calc']))->pluck('key')->all();

        $rowKey = 'church_'.$church->id;
        $values = array_intersect_key($input['values'], array_flip($allowed));
        $paths = [];
        $payload = ['stats' => [$rowKey => []]];
        foreach ($values as $col => $value) {
            $paths[] = "{$section['key']}.{$rowKey}.{$col}";
            $payload[$section['key']][$rowKey][$col] = $value;
        }

        if ($paths) {
            $submission = SubmissionService::saveDraft($submission, $payload, [], $request->user(), $paths);
        }

        $row = SubmissionService::syncRowStatus($submission, $church, $request->user());

        if (! empty($input['mark_filled'])) {
            $this->assertRowFillable($submission, $definition, $section, $rowKey, $church);
            $row->status = 'filled';
            $row->save();
        }

        return response()->json([
            'row_status' => $row?->status,
            'completeness_pct' => (float) ($row?->completeness_pct ?? 0),
            'answers_version' => $submission->refresh()->answers_version,
        ]);
    }

    /** "Submit {Month} report" — allowed once every active church is filled. */
    public function submitGrid(Request $request, District $district): JsonResponse
    {
        $form = $this->monthlyForm();
        $this->canFillDistrict($request, $district, $form) ?: abort(403);

        $input = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'declaration' => ['required', 'accepted'],
        ]);
        [$year, $month] = array_map('intval', explode('-', $input['month']));
        $period = $this->monthPeriod($year, $month);
        abort_unless($period, 404);

        $submission = $this->submissionFor($form, $period, $district);
        abort_unless($submission, 404, 'Nothing to submit yet.');
        abort_unless((int) $submission->district_id === (int) $district->id, 403);

        $answers = $submission->answers ?? [];
        $answers['decl'] = ($answers['decl'] ?? []) + ['declaration' => true];
        $submission->answers = $answers;
        $submission->save();

        $submission = SubmissionService::submit(
            $submission, $request->user(),
            $request->input('acknowledged_warnings', []), $request->input('warning_notes', []),
        );

        return response()->json(['status' => $submission->status, 'reference_no' => $submission->reference_no]);
    }

    /** Quarterly tab: the quarter's forms, their status and missing-month blockers. */
    public function quarter(Request $request, District $district): JsonResponse
    {
        $input = $request->validate(['year' => ['required', 'integer'], 'quarter' => ['required', 'integer', 'min:1', 'max:4']]);
        $data = $this->quarterData($request, $district, (int) $input['year'], (int) $input['quarter']);

        return response()->json($data);
    }

    /**
     * A recipient of the form waives one subject's period (D64); reminders, the overdue sweep and
     * the send gate then skip it. Body {form_id, period_id, subject_type, subject_id, reason}; the
     * old body {district_id, form_id, period_id, reason} is still accepted.
     */
    public function storeWaiver(Request $request): JsonResponse
    {
        $input = $request->validate([
            'form_id' => ['required', 'integer', 'exists:forms,id'],
            'period_id' => ['required', 'integer', 'exists:periods,id'],
            'subject_type' => ['nullable', 'string', 'in:district,zone,church'],
            'subject_id' => ['required_with:subject_type', 'nullable', 'integer'],
            'district_id' => ['required_without:subject_type', 'nullable', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $form = Form::query()->findOrFail($input['form_id']);
        abort_unless($this->canWaive($request, $form), 403);

        $type = $input['subject_type'] ?? 'district';
        $subjectId = (int) ($input['subject_id'] ?? $input['district_id']);
        $columns = match ($type) {
            'church' => ($c = Church::query()->findOrFail($subjectId)) ? ['church_id' => $c->id, 'district_id' => $c->district_id] : [],
            'zone' => ['zone_id' => Zone::query()->findOrFail($subjectId)->id],
            default => ['district_id' => District::query()->findOrFail($subjectId)->id],
        };

        $waiver = PeriodWaiver::query()->create([
            'form_id' => $form->id, 'period_id' => (int) $input['period_id'], 'subject_type' => $type,
            'reason' => $input['reason'],
            'conference_id' => $request->user()->conference_id,
            'granted_by' => $request->user()->id,
            'granted_at' => now(),
        ] + $columns);
        AuditLogger::record('waiver.grant', $waiver->conference_id, $request->user()->id, 'period_waiver', $waiver->id,
            ['form_id' => $form->id, 'period_id' => $waiver->period_id, 'subject_type' => $type, 'subject_id' => $subjectId]);

        return response()->json(['waiver' => $waiver], 201);
    }

    public function destroyWaiver(Request $request, PeriodWaiver $waiver): JsonResponse
    {
        abort_unless($this->canWaive($request, $waiver->form), 403);
        AuditLogger::record('waiver.revoke', $waiver->conference_id, $request->user()->id, 'period_waiver', $waiver->id);
        $waiver->delete();

        return response()->json(['deleted' => true]);
    }

    /** The flat district list (several-zone viewers): district, zone, month status. */
    public function districts(Request $request): JsonResponse
    {
        $form = $this->monthlyForm();
        [$year, $month] = $this->monthParam($request);
        $period = $this->monthPeriod($year, $month);

        $on = $period?->starts_on->toDateString() ?? StructureTimeline::today();
        $query = ReportScope::rosterDistrictsQuery($request->user(), $form, $on);
        abort_unless($query !== null, 403);
        if ($request->filled('zone')) {
            $query->whereIn('id', StructureTimeline::districtIds((int) $request->input('zone'), $on));
        }
        $zones = Zone::query()->get(['id', 'name'])->keyBy('id');

        $subs = $period ? Submission::query()
            ->where('form_id', $form->id)->where('period_id', $period->id)
            ->whereIn('district_id', (clone $query)->pluck('id'))
            ->get()->keyBy('district_id') : collect();
        $waivers = $period ? PeriodWaiver::query()->where('subject_type', 'district')
            ->where('form_id', $form->id)->where('period_id', $period->id)
            ->whereIn('district_id', (clone $query)->pluck('id'))->get()->keyBy('district_id') : collect();

        $rows = $query->orderBy('name')->get()->map(function (District $d) use ($subs, $waivers, $on, $zones) {
            $sub = $subs->get($d->id);
            $zoneId = StructureTimeline::zoneOf($d->id, $on) ?? (int) $d->zone_id;

            return [
                'district_id' => $d->id,
                'name' => $d->name,
                'zone' => $zones->get($zoneId)?->name,
                'zone_id' => $zoneId,
                'churches' => count(StructureTimeline::churchIds($d->id, $on)),
                'status' => $waivers->has($d->id) ? 'waived' : ReportScope::displayStatus($sub),
                'is_late' => (bool) ($sub?->is_late ?? false),
                'submitted_at' => $sub?->submitted_at?->toIso8601String(),
            ];
        })->values();

        return response()->json([
            'month' => ['year' => $year, 'number' => $month],
            'districts' => $rows,
            'summary' => [
                'submitted' => $rows->whereIn('status', ['submitted', 'late'])->count(),
                'late' => $rows->where('is_late', true)->count(),
                'missing' => $rows->where('status', 'not_started')->count(),
                'total' => $rows->count(),
            ],
        ]);
    }

    // --- internals -----------------------------------------------------------

    private function monthlyForm(): Form
    {
        // The church grid's form is a figure source (D81): CUC's President's report.
        $key = FigureSources::form('church_grid');
        $form = $key === null ? null : Form::query()->where('key', $key)->readable()->first();
        abort_unless($form, 404, 'The monthly church report form is not published.');

        return $form;
    }

    /** @return array{0: int, 1: int} */
    private function monthParam(Request $request): array
    {
        $input = $request->validate(['month' => ['nullable', 'regex:/^\d{4}-\d{2}$/']]);
        if (! empty($input['month'])) {
            return array_map('intval', explode('-', $input['month']));
        }
        $now = ConferenceClock::now();

        return [(int) $now->year, (int) $now->month];
    }

    /**
     * The period the President's report is filled in for this month: the month itself while the
     * monthly version governs, the quarter containing it once the quarterly version does (D70).
     */
    private function monthPeriod(int $year, int $month): ?Period
    {
        $monthly = Period::query()->where('cycle', 'monthly')->where('year', $year)->where('number', $month)->first();
        $key = FigureSources::form('church_grid');
        $form = $key === null ? null : Form::query()->where('key', $key)->first();
        if ($form && $monthly && ! $form->appliesToPeriod($monthly)) {
            $quarterly = Period::query()->where('cycle', 'quarterly')->where('year', $year)
                ->where('number', intdiv($month - 1, 3) + 1)->first();
            if ($quarterly && $form->appliesToPeriod($quarterly)) {
                return $quarterly;
            }
        }

        return $monthly;
    }

    private function submissionFor(Form $form, Period $period, District $district): ?Submission
    {
        return Submission::query()
            ->where('form_id', $form->id)->where('period_id', $period->id)
            ->where('district_id', $district->id)->first();
    }

    /** The churches listed in the district on the period's start (L17; else today), by name. */
    private function activeChurches(District $district, ?Period $period = null): Collection
    {
        $on = $period?->starts_on->toDateString() ?? StructureTimeline::today();

        return Church::query()->whereIn('id', StructureTimeline::churchIds($district->id, $on))->orderBy('name')->get();
    }

    private function churchInDistrict(Church $church, District $district, Period $period): bool
    {
        return in_array($church->id, StructureTimeline::churchIds($district->id, $period->starts_on->toDateString()), true);
    }

    /**
     * Read access: the district must be inside the viewer's roster for this form, on the period's
     * start or today (a retired district's past months stay readable; a district that joined the
     * viewer's zone shows its history, as its reports do).
     */
    private function canSeeDistrict(Request $request, District $district, Form $form, ?Period $period = null): void
    {
        $dates = array_unique(array_filter([$period?->starts_on->toDateString(), StructureTimeline::today()]));
        foreach ($dates as $on) {
            $roster = ReportScope::rosterDistrictsQuery($request->user(), $form, $on);
            abort_if($roster === null, 403);
            if ($roster->whereKey($district->id)->exists()) {
                return;
            }
        }
        abort(403);
    }

    /** Write access: district fill rights *and* the district is the reporter's own subject. */
    private function canFillDistrict(Request $request, District $district, Form $form): bool
    {
        if (! ReportScope::canFill($request->user(), $form)) {
            return false;
        }
        try {
            return (int) SubmissionService::subjectFor($request->user(), $form)['district_id'] === (int) $district->id;
        } catch (AppException) {
            return false;
        }
    }

    /** Recipients of the form with reports.waive (D64): the receiving unit decides on its reports. */
    private function canWaive(Request $request, ?Form $form): bool
    {
        return $form !== null && $request->user()->hasPermissionTo('reports.waive')
            && RecipientResolver::isRecipient($request->user(), $form);
    }

    /**
     * The quarter's district-level quarterly forms with status and the months still missing (not
     * submitted and not waived) of the monthly forms the send gate waits for: the same
     * `send_gate_monthly_forms` reporting policy the send gate reads (review S7), the quarterly cycle's
     * for the page, each form's own (a form override included) for its `blocked`.
     */
    private function quarterData(Request $request, District $district, int $year, int $quarter): array
    {
        $quarterPeriod = Period::query()->where('cycle', 'quarterly')->where('year', $year)->where('number', $quarter)->first();
        $quarterStart = $quarterPeriod?->starts_on ?? Carbon::create($year, ($quarter - 1) * 3 + 1, 1);
        $missingByKeys = [];
        $missingFor = function (array $keys) use (&$missingByKeys, $district, $year, $quarter, $quarterStart): array {
            $keys = array_values(array_unique(array_filter($keys, 'is_string')));
            sort($keys);

            return $missingByKeys[implode('|', $keys)] ??= $keys === [] ? []
                : SubmissionService::missingMonthlyMonthsFor((int) $district->id, $year, $quarter, $quarterStart, $keys);
        };
        $missingMonths = $missingFor((array) ReportingRules::cycleValue((int) $district->conference_id, 'quarterly',
            Carbon::parse($quarterStart)->toDateString(), 'send_gate_monthly_forms'));

        $user = $request->user();
        // District-level in that quarter (D65, L118: the version governing the quarter decides).
        // Readable (L145); a retired form shows only where its report was already started.
        $forms = Form::query()->readable()->where('cycle', 'quarterly')->get()
            ->filter(fn (Form $f) => ($quarterPeriod ? $f->subjectLevelFor($quarterPeriod) : $f->subject_level) === 'district')
            ->filter(fn (Form $f) => ReportScope::canFill($user, $f, 'district')
                || ReportScope::rosterDistrictsQuery($user, $f)?->whereKey($district->id)->exists())
            ->values();

        $items = [];
        $submitted = 0;
        foreach ($forms as $f) {
            $sub = $quarterPeriod ? Submission::query()
                ->where('form_id', $f->id)->where('period_id', $quarterPeriod->id)
                ->where('district_id', $district->id)->first() : null;
            if (! $sub && $quarterPeriod && ! $f->isOpenFor($quarterPeriod)) {
                continue;
            }
            $status = ReportScope::displayStatus($sub);
            if ($sub && in_array($sub->status, ['submitted', 'received'], true)) {
                $submitted++;
            }
            $items[] = [
                'form' => ['key' => $f->key, 'title' => $f->displayName()],
                'submission_id' => $sub?->id,
                'display_status' => $status,
                'completeness_pct' => (float) ($sub?->completeness_pct ?? 0),
                'due_on' => $quarterPeriod ? $f->dueOn($quarterPeriod)->toDateString() : null,
                'blocked' => $quarterPeriod !== null
                    && $missingFor(array_diff((array) ReportingRules::value($f, $quarterPeriod, 'send_gate_monthly_forms'), [$f->key])) !== [],
            ];
        }

        return [
            'period_id' => $quarterPeriod?->id,
            'label' => "Q{$quarter} {$year}",
            'submitted' => $submitted,
            'total' => count($items),
            'missing_months' => $missingMonths,
            'forms' => $items,
        ];
    }

    /**
     * "Mark filled" needs the row's required cells populated and no error-level
     * row check against this church (running totals, returners > membership).
     */
    private function assertRowFillable(Submission $submission, Definition $definition, array $section, string $rowKey, Church $church): void
    {
        $row = ($submission->answers ?? [])[$section['key']][$rowKey] ?? [];
        $missing = [];
        foreach ($definition->columnsOf($section) as $column) {
            if (empty($column['required']) || ! empty($column['calc']) || ! empty($column['read_only'])) {
                continue;
            }
            if (($row[$column['key']] ?? null) === null || ($row[$column['key']] ?? '') === '') {
                $missing[] = $column['label']['en'] ?? $column['key'];
            }
        }
        if ($missing) {
            throw AppException::invalid('row_incomplete', 'answers', [], 'Still empty in '.$church->name.': '.implode(', ', array_slice($missing, 0, 4)));
        }

        [, , , , $extras] = SubmissionService::contextData($submission);
        $errors = array_filter(
            Checks::evaluate($definition, $submission->answers ?? [], [], [], [], [], $extras),
            fn ($v) => $v['severity'] === 'error' && $v['row'] === $rowKey,
        );
        if ($errors) {
            $first = array_values($errors)[0];
            throw AppException::invalid('check_failed', 'answers', [], $first['message']);
        }
    }
}
