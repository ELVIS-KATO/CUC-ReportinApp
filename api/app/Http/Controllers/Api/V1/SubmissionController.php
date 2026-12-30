<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Forms\Definition;
use App\Forms\LabelTokens;
use App\Forms\NaFlags;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\District;
use App\Models\DraftFieldEdit;
use App\Models\EditRequest;
use App\Models\Form;
use App\Models\Period;
use App\Models\Posting;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Models\Zone;
use App\Services\AuditLogger;
use App\Services\Export\PaperData;
use App\Services\Forms\VersionMove;
use App\Services\GivingAccess;
use App\Services\NotificationService;
use App\Services\ReceiptService;
use App\Services\RecipientResolver;
use App\Services\Reports\ChurchFigures;
use App\Services\Reports\RosterAcrossForms;
use App\Services\ReportScope;
use App\Services\SectionVisibility;
use App\Services\SignOffService;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionEditService;
use App\Services\SubmissionService;
use App\Services\Translations\FormLabels;
use App\Services\Treasury\RollupFill;
use App\Services\Treasury\SignOffRequirements;
use App\Support\ConferenceClock;
use App\Support\Rules\WarningNotes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SubmissionController extends Controller
{
    /**
     * The list rows' edit requests and fillers, read once for a page or tree (L176): submission id
     * => ['requests' => Collection<EditRequest>, 'filled_by' => list<{id, name}>]. Null: read per report.
     *
     * @var array<int, array{requests: Collection, filled_by: list<array{id: int, name: string}>}>|null
     */
    private ?array $rowExtras = null;

    /** Get or create the caller's draft for a form and period. */
    public function draft(Request $request, Form $form, Period $period): JsonResponse
    {
        $input = $request->validate(['church_id' => ['nullable', 'integer']]);
        // D70: the version governing the period decides its cycle (a version may change it).
        abort_if(! $form->appliesToPeriod($period), 422, 'That period does not belong to this form’s cycle.');
        $level = $form->versionForPeriod($period)?->subject_level;
        abort_unless(ReportScope::canFill($request->user(), $form, $level), 403);
        $submission = SubmissionService::draft($request->user(), $form, $period, isset($input['church_id']) ? (int) $input['church_id'] : null);

        return $this->withAnswers($request, $submission, 'draft');
    }

    /** Save draft answers (autosave). Body: { answers: {...}, na_flags: {...} } */
    public function save(Request $request, Submission $submission): JsonResponse
    {
        $this->canFill($request, $submission);
        $input = $request->validate([
            // L193: a save that names only `na_flags.<key>` paths may send `{}`; a whole-document
            // save (no paths) still needs answers, so an empty one never replaces the draft's.
            'answers' => ['present', 'array', 'required_without:changed_paths'],
            'na_flags' => ['nullable', 'array'],
            'changed_paths' => ['nullable', 'array'],
            'changed_paths.*' => ['string', 'regex:/^[A-Za-z0-9_]+(\.([A-Za-z0-9_]+|~[a-z0-9]{10})){0,4}$/'],
            'base_version' => ['nullable', 'integer', 'min:1'],
            'resolved_paths' => ['nullable', 'array'],
            'resolved_paths.*' => ['string', 'regex:/^[A-Za-z0-9_]+(\.([A-Za-z0-9_]+|~[a-z0-9]{10})){0,4}$/'],
            // D45: the version number the client filled against (an offline save after a move).
            'form_version' => ['nullable', 'integer', 'min:1'],
        ]);
        // L196: a mark is true or false (keys may hold dots, so they are checked here).
        NaFlags::assertValues($request->input('na_flags'));
        $submission = SubmissionService::saveDraft(
            $submission,
            $input['answers'],
            // L190, L193: a mark changes only where `changed_paths` names `na_flags.<key>`.
            $input['na_flags'] ?? null,
            $request->user(),
            $input['changed_paths'] ?? null,
            isset($input['base_version']) ? (int) $input['base_version'] : null,
            $input['resolved_paths'] ?? null,
            isset($input['form_version']) ? (int) $input['form_version'] : null,
            $droppedRows,
        );
        // L334: the rows the save dropped as blank, so the app never works them out.
        $response = $this->withAnswers($request, $submission, 'save', ['dropped_rows' => (object) ($droppedRows ?? [])]);
        // Phase 11 (L307.4, B7): a value typed into a locked roll-up field is ignored, with a warning.
        if (RollupFill::has((array) ($submission->formVersion?->definition ?? []))) {
            // Read back as objects, so an empty object (`dropped_rows`, `na_flags`) stays `{}`.
            $data = $response->getData();
            $data->rollup_ignored = RollupFill::ignored($submission, (array) $input['answers'], $input['changed_paths'] ?? null);
            $response->setData($data);
        }

        return $response;
    }

    /** Submit. Body: { acknowledged_warnings: [...], warning_notes: {...} } */
    public function submit(Request $request, Submission $submission): JsonResponse
    {
        $this->canFill($request, $submission);
        $input = $request->validate([
            'acknowledged_warnings' => ['nullable', 'array'],
            'acknowledged_warnings.*' => ['string'],
        ]);
        $submission = SubmissionService::submit(
            $submission,
            $request->user(),
            $input['acknowledged_warnings'] ?? [],
            WarningNotes::from($request->input('warning_notes')),
        );

        return $this->withAnswers($request, $submission, 'submit');
    }

    /** Recalculated answers, completeness and violations — exactly what submit() checks. */
    public function preview(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);
        $result = SubmissionService::preview($submission);
        // L146: answers the version no longer asks for are kept but never read back.
        $result['answers'] = VersionMove::unread($result['answers']);

        // Section visibility: hidden sections' answers and "missing" markers drop out.
        if (! SectionVisibility::canSeeAll($request->user(), $submission)) {
            $definition = $submission->formVersion->definition;
            [$filtered, $answers] = SectionVisibility::filter($definition, $result['answers'], $request->user(), $submission);
            $hidden = array_diff(
                array_column($definition['sections'] ?? [], 'key'),
                array_column($filtered['sections'] ?? [], 'key'),
            );
            $result['answers'] = $answers;
            $result['completeness']['missing'] = array_values(array_filter(
                $result['completeness']['missing'] ?? [],
                fn ($m) => ! collect($hidden)->contains(fn ($s) => str_starts_with((string) $m, $s.'.')),
            ));
        }
        // D2: a preview that returns members' giving is a read, audited once.
        if (GivingAccess::givingSections($submission->formVersion->definition) !== []
            && GivingAccess::canViewSubmission($request->user(), $submission)) {
            GivingAccess::record($request->user(), $submission, 'preview');
        }

        return response()->json($result);
    }

    /**
     * Send a submitted report back for correction. Body: { note }. A recipient of the form (any
     * recipient unit, D64, D74), or for treasury forms the pastorate of the subject's district (D3).
     */
    public function sendBack(Request $request, Submission $submission): JsonResponse
    {
        $user = $request->user();
        $this->canView($request, $submission);
        // L315.4: a week of an audited period is refused with 409 period_audited, not 403.
        abort_unless(self::mayReturn($user, $submission, evenIfAudited: true), 403);
        $input = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $submission = SubmissionService::returnToAuthor($submission, $user, $input['note']);

        return $this->withAnswers($request, $submission, 'return');
    }

    /** Mark a submitted report received for the caller's receiving unit ("Date received"). */
    public function received(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);
        $submission = SubmissionService::markReceived($submission, $request->user());

        return $this->withAnswers($request, $submission, 'received');
    }

    /** A recipient asks the filler to review the report; no status change. Body: { note } */
    public function review(Request $request, Submission $submission): JsonResponse
    {
        $user = $request->user();
        $this->canView($request, $submission);
        abort_unless(Gate::forUser($user)->allows('review', $submission), 403);
        $input = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        SubmissionRevision::create([
            'conference_id' => $submission->conference_id,
            'submission_id' => $submission->id,
            'version' => ($submission->revisions()->max('version') ?? 0) + 1,
            'snapshot' => ['status' => $submission->status],
            'action' => 'review',
            'actor_id' => $user->id,
            'note' => $input['note'],
        ]);
        AuditLogger::record('submission.review_requested', $submission->conference_id, $user->id, 'submission', $submission->id,
            ['reference_no' => $submission->reference_no]);
        NotificationService::notify(
            SubmissionService::subjectReporters($submission)->reject(fn (User $u) => $u->id === $user->id),
            $submission->conference_id, 'report_review_requested',
            ['form' => $submission->form->displayName(), 'subject' => SubmissionService::subjectName($submission),
                'reference' => (string) $submission->reference_no, 'name' => $user->name, 'note' => $input['note']],
            ['submission_id' => $submission->id, 'note' => $input['note']],
        );

        return $this->withAnswers($request, $submission->refresh(), 'review');
    }

    /** Edit a sent report inside its window or a live grant (D26, D35, D50). */
    public function edit(Request $request, Submission $submission): JsonResponse
    {
        $this->canFill($request, $submission);
        $input = $request->validate([
            // L193: an edit that only sets or lifts N/A marks sends no answers and names only `na_flags.<key>`.
            'answers' => ['present', 'array'],
            'changed_paths' => ['required', 'array', 'min:1'],
            'changed_paths.*' => ['string', 'regex:/^[A-Za-z0-9_]+(\.([A-Za-z0-9_]+|~[a-z0-9]{10})){0,4}$/'],
            'note' => ['nullable', 'string', 'max:2000'],
            'base_version' => ['nullable', 'integer', 'min:1'],
            'acknowledged_warnings' => ['nullable', 'array'],
            'acknowledged_warnings.*' => ['string'],
            // L182: what the edit would do, with nothing saved.
            'dry_run' => ['nullable', 'boolean'],
            // L190, L193: the marks named by `na_flags.<key>` paths (true sets, false lifts).
            'na_flags' => ['nullable', 'array'],
        ]);
        // L196: a mark is true or false. L191, L193: notes per acknowledged warning, kept with the
        // edit as at a send.
        NaFlags::assertValues($request->input('na_flags'));
        $notes = WarningNotes::from($request->input('warning_notes'));
        $base = isset($input['base_version']) ? (int) $input['base_version'] : null;
        if ($request->boolean('dry_run')) {
            return response()->json(SubmissionEditService::preview($submission, $request->user(), $input['answers'], $input['changed_paths'],
                $input['na_flags'] ?? null, $base));
        }
        $submission = SubmissionEditService::edit($submission, $request->user(), $input['answers'], $input['changed_paths'],
            $input['note'] ?? null, $input['acknowledged_warnings'] ?? [], $input['na_flags'] ?? null, $notes, $base);

        return $this->withAnswers($request, $submission, 'edit');
    }

    /** Field-level history of edits to a sent report. */
    public function changes(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);

        return response()->json(['data' => SubmissionEditService::changes($submission, $request->user())]);
    }

    /** "Ask to edit" after the edit window closed. Body: { reason } */
    public function requestEdit(Request $request, Submission $submission): JsonResponse
    {
        $this->canFill($request, $submission);
        $input = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $editRequest = SubmissionEditService::requestEdit($submission, $request->user(), $input['reason']);

        return response()->json(['edit_request' => [
            'id' => $editRequest->id, 'status' => $editRequest->status, 'reason' => $editRequest->reason,
            'requested_at' => $editRequest->created_at?->toIso8601String(),
        ]], 201);
    }

    /** The pastor (or an associate) of the subject's district confirms a treasury report (D3). */
    public function signOff(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);
        $submission = SignOffService::pastorSignOff($submission, $request->user());

        return $this->withAnswers($request, $submission, 'sign_off');
    }

    /** Return rights: a recipient of the form, or the district pastorate for treasury forms. */
    public static function mayReturn(User $user, Submission $submission, bool $evenIfAudited = false): bool
    {
        if (! $user->hasPermissionTo('reports.return') || $submission->status !== 'submitted') {
            return false;
        }
        $may = RecipientResolver::canActOn($user, $submission)
            || ($submission->form->filler === 'treasury' && $submission->district_id !== null
                && $user->currentDistrictIds()->contains((int) $submission->district_id));

        // L315.4: nothing reopens an audited period (the return itself answers 409 period_audited).
        return $may && ($evenIfAudited || SignOffRequirements::auditedPeriod($submission) === null);
    }

    /** Version history: action, actor, note, created_at. */
    public function revisions(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);

        $data = $submission->revisions()
            ->with('actor:id,name')
            ->orderBy('version')
            ->get()
            ->map(fn (SubmissionRevision $r) => [
                'version' => $r->version,
                'action' => $r->action,
                'actor' => $r->actor ? ['id' => $r->actor->id, 'name' => $r->actor->name] : null,
                'note' => $r->note,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values();

        return response()->json(['data' => $data]);
    }

    /** Status filter values that only exist on the roster (a district can be "missing"). */
    private const ROSTER_STATUSES = ['missing', 'not_due', 'on_time', 'late'];

    /** Every word of the `status` filter, as a regex alternation. */
    private const STATUS_WORDS = 'draft|submitted|returned|missing|not_due|on_time|late';

    /** The `unit` and `quarter` filters (L199), shared by the list, the roster and the export. */
    public const UNIT_QUARTER_RULES = [
        'unit' => ['nullable', 'string', 'in:mine,received'],
        'quarter' => ['nullable', 'string', 'regex:/^\d{4}-Q[1-4]$/'],
    ];

    /** `month` and `quarter` name two windows: only one may be given. */
    public static function rejectMonthWithQuarter(Request $request): void
    {
        if ($request->filled('month') && $request->filled('quarter')) {
            throw ValidationException::withMessages(['quarter' => 'Choose a month or a quarter, not both.']);
        }
    }

    /** The most reports the grouped tree holds (G8: beyond it `meta.truncated` says so). */
    private const GROUPED_LIMIT = 5000;

    /** The submissions this user may view, filtered and paginated (build prompt section 11.2). */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'form' => ['nullable', 'string'],
            'period' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer'],
            'zone' => ['nullable', 'integer'],
            // L191: one district id or a comma list (`12,15`), each one the caller sees.
            'district' => ['nullable', 'string', 'max:500', 'regex:/^\d+(,\d+)*$/'],
            // L346: one church the caller sees (the list and its month strip; `grouped` is by district).
            'church' => ['nullable', 'integer', 'min:1'],
            // L183: one status or a comma list (`submitted,returned`), each a known one.
            'status' => ['nullable', 'string', 'max:100', 'regex:/^('.self::STATUS_WORDS.')(,('.self::STATUS_WORDS.'))*$/'],
            'late' => ['nullable', 'boolean'],
            'grouped' => ['nullable', 'boolean'],
            'group' => ['nullable', 'string', 'in:zone,department'],
            'sort' => ['nullable', 'string', 'in:recent'],
            // Phase 6 (L176): the month a report's period ends in; a department key or `officers`.
            'month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'department' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            // Phase 7 (L199): the caller's own units' forms; the calendar quarter a period ends in.
            ...self::UNIT_QUARTER_RULES,
        ]);
        self::rejectMonthWithQuarter($request);

        // Read-only: postings and delegations are read once for every row's rights.
        return $request->user()->withPostingMemo(function () use ($request) {
            // L191 (as F3): a district outside the caller's view is refused, not answered with an empty list.
            abort_unless(ReportScope::seesDistricts($request->user(), ReportScope::districtList($request->query('district'))),
                403, __('cuc.errors.district_outside_scope'));
            // L346: a church outside the caller's view is refused the same way.
            abort_unless(! $request->filled('church') || ReportScope::seesChurch($request->user(), (int) $request->query('church')),
                403, __('cuc.errors.church_outside_scope'));

            return $this->list($request);
        });
    }

    private function list(Request $request): JsonResponse
    {
        $filters = $request->only(['form', 'period', 'year', 'zone', 'district', 'status', 'late', 'sort', 'month', 'department', 'unit', 'quarter']);
        if ($request->boolean('grouped')) {
            return $this->grouped($request, $filters);
        }
        // L346: the list (and its month strip) narrows to one church; the grouped tree ignores it.
        $filters += $request->filled('church') ? ['church' => (int) $request->query('church')] : [];
        $this->rejectRosterStatus($filters);

        $query = ReportScope::filteredSubmissionsQuery($request->user(), $filters);

        $page = $query->paginate(25);
        $this->rowExtras = $this->rowExtras($page->getCollection());
        $seeContacts = $request->user()->hasPermissionTo('reports.view.all')
            || $request->user()->hasPermissionTo('reports.view.seen_by');
        $pastors = $seeContacts ? $this->districtPastors($page->getCollection()->pluck('district_id')->filter()->unique()->all()) : collect();

        $data = $page->getCollection()->map(fn (Submission $s) => $this->present($s, false, $seeContacts, $pastors))->values();
        $meta = [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
        if (! empty($filters['year'])) {
            $meta['months'] = $this->monthCounts($request->user(), $filters);
        }

        return response()->json(['data' => $data, 'meta' => $meta]);
    }

    /**
     * L183: the reports matching the filters (every page; the `month` filter left out, so the strip
     * shows every month) counted by the month their period ends: `{"1": n, …, "12": n}`.
     *
     * @return array<int, int>
     */
    private function monthCounts(User $user, array $filters): array
    {
        // L193: the strip counts by the year the period ends, as `month=` filters (a period labelled
        // with one year that ends in the next counts under the year it ends).
        $year = (int) $filters['year'];
        $byPeriod = ReportScope::filteredSubmissionsQuery($user, array_diff_key($filters, ['month' => 1, 'quarter' => 1, 'sort' => 1, 'year' => 1]))
            ->whereHas('period', fn (Builder $p) => $p->whereBetween('ends_on', ["{$year}-01-01", "{$year}-12-31"]))
            ->setEagerLoads([])->reorder()->toBase()
            ->select('period_id')->selectRaw('count(*) as n')->groupBy('period_id')
            ->pluck('n', 'period_id');
        $months = array_fill_keys(range(1, 12), 0);
        if ($byPeriod->isNotEmpty()) {
            foreach (Period::query()->whereIn('id', $byPeriod->keys())->get(['id', 'ends_on']) as $period) {
                $months[(int) $period->ends_on->format('n')] += (int) $byPeriod[$period->id];
            }
        }

        return $months;
    }

    /**
     * The scoped submissions as a tree instead of pages. `group=zone` (default) nests
     * zone → district; `group=department` (reports.view.all only) nests owning
     * department → zone → district. Departmentals always get zone-first because their
     * scope already is one department. Zone-level reports hang directly off their zone.
     *
     * Roster mode: with a district-level `form` and a `period`, every active district
     * the user is expected to see appears — with no submission as a `missing` node —
     * and zone nodes carry expected/submitted/on_time/late/missing counts.
     *
     * @param  array{form?: string, period?: int, year?: int, zone?: int, district?: int, status?: string, late?: bool}  $filters
     */
    private function grouped(Request $request, array $filters): JsonResponse
    {
        $user = $request->user();
        $byDepartment = $user->hasPermissionTo('reports.view.all') && $request->query('group') === 'department';
        $roster = $this->rosterContext($user, $filters);
        if ($roster === null) {
            $this->rejectRosterStatus($filters);
        }

        // Roster mode filters status/late per district node, after the zone counts are taken.
        $queryFilters = $roster === null ? $filters : array_diff_key($filters, ['status' => 1, 'late' => 1]);
        // G8: one more than the limit tells whether the tree is cut.
        $submissions = ReportScope::filteredSubmissionsQuery($user, $queryFilters)->limit(self::GROUPED_LIMIT + 1)->get();
        $truncated = $submissions->count() > self::GROUPED_LIMIT;
        $submissions = $submissions->take(self::GROUPED_LIMIT)->values();
        $meta = ['truncated' => $truncated, 'limit' => self::GROUPED_LIMIT];
        $this->rowExtras = $this->rowExtras($submissions);

        $seeContacts = $user->hasPermissionTo('reports.view.all')
            || $user->hasPermissionTo('reports.view.seen_by');

        if ($roster !== null) {
            return $this->rosterTree($user, $roster, $submissions, $filters, $byDepartment, $seeContacts, $meta);
        }

        $pastors = $seeContacts
            ? $this->districtPastors($submissions->pluck('district_id')->filter()->unique()->all())
            : collect();

        $groups = [];
        foreach ($submissions as $s) {
            $specs = [];
            if ($byDepartment) {
                $dept = $s->form->department;
                $specs[] = ['key' => 'dept:'.($dept?->id ?? 0), 'label' => $dept?->name, 'sort' => $dept?->sort ?? 9999];
            }
            $zone = $s->zone ?? $s->district?->zone;
            $specs[] = ['key' => 'zone:'.($zone?->id ?? 0), 'label' => $zone?->name, 'sort' => $zone?->sort ?? 9999, 'code' => $zone?->code, 'type' => $zone?->type];
            if ($s->district_id) {
                $specs[] = ['key' => 'district:'.$s->district_id, 'label' => $s->district?->name, 'sort' => 0];
            }

            $item = $this->present($s, false, $seeContacts, $pastors);
            $level = &$groups;
            foreach ($specs as $i => $spec) {
                $pos = null;
                foreach ($level as $j => $node) {
                    if ($node['key'] === $spec['key']) {
                        $pos = $j;
                        break;
                    }
                }
                if ($pos === null) {
                    $level[] = $this->node($spec['key'], $spec['label'], $spec['sort'])
                        + (array_key_exists('code', $spec) ? ['code' => $spec['code'], 'type' => $spec['type']] : []);
                    $pos = count($level) - 1;
                }
                $level[$pos]['count']++;
                if ($i === count($specs) - 1) {
                    $level[$pos]['submissions'][] = $item;
                    break;
                }
                $level = &$level[$pos]['children'];
            }
            unset($level);
        }

        return response()->json([
            'groups' => $this->sortNodes($groups),
            'total' => $submissions->count(),
            'roster' => null,
            'meta' => $meta,
        ]);
    }

    /**
     * Roster mode is on when a district-level form and a period are both chosen and the
     * user can view that form somewhere.
     *
     * @return array{form: Form, period: Period, districts: Builder}|null
     */
    private function rosterContext(User $user, array $filters): ?array
    {
        if (empty($filters['form']) || empty($filters['period'])) {
            return null;
        }
        $form = Form::query()->where('key', $filters['form'])->first();
        $period = Period::query()->find((int) $filters['period']);
        // District-level in that period: the version governing it decides (D65, L118).
        if (! $form || ! $period || $form->subjectLevelFor($period) !== 'district') {
            return null;
        }
        // The structure listed on the period's start (L17): its districts, and their zones then.
        $on = $period->starts_on->toDateString();
        $districts = ReportScope::rosterDistrictsQuery($user, $form, $on);
        if ($districts === null) {
            return null;
        }
        $districts
            ->when(! empty($filters['zone']), fn (Builder $q) => $q->whereIn('id', StructureTimeline::districtIds((int) $filters['zone'], $on)))
            ->when(ReportScope::districtList($filters['district'] ?? null) !== [], fn (Builder $q) => $q->whereKey(ReportScope::districtList($filters['district'])));

        return ['form' => $form, 'period' => $period, 'districts' => $districts];
    }

    /** missing/on_time/late only make sense against a roster; elsewhere they are a client error. */
    private function rejectRosterStatus(array $filters): void
    {
        if (array_intersect(ReportScope::statusList($filters['status'] ?? null), self::ROSTER_STATUSES) !== []) {
            throw ValidationException::withMessages([
                'status' => 'This status filter needs a district-level form and a period (grouped view).',
            ]);
        }
    }

    /**
     * Zone → district tree over the roster: one node per expected district (missing ones
     * included) plus any district that submitted while outside the roster (e.g. since
     * deactivated — shown, but not counted against its zone).
     *
     * @param  array{form: Form, period: Period, districts: Builder}  $roster
     */
    private function rosterTree(User $user, array $roster, Collection $submissions, array $filters, bool $byDepartment, bool $seeContacts, array $meta): JsonResponse
    {
        // G7: whether the caller may see the church figures' forms for each district.
        $figures = new ChurchFigures($user, $roster['period']);
        $form = $roster['form'];
        $dueOn = $form->dueOn($roster['period'])->toDateString();
        // L171, L194: a district with no report is missing only once the due day has passed
        // (the conference's today, L187); before that it is not due yet.
        $pastDue = $form->pastDue($roster['period']);
        $rosterDistricts = $roster['districts']->with('zone')->get()->keyBy('id');
        $byDistrict = $submissions->whereNotNull('district_id')->groupBy('district_id');
        $extraIds = $byDistrict->keys()->map(fn ($id) => (int) $id)->diff($rosterDistricts->keys());
        $districts = $extraIds->isEmpty() ? $rosterDistricts : $rosterDistricts->union(
            District::query()->with('zone')->whereIn('id', $extraIds)->get()->keyBy('id')
        );

        // Zone leaders see their pastors too: the roster is about chasing missing reports.
        $withPastors = $seeContacts || $user->hasPermissionTo('reports.view.zone');
        $pastors = $withPastors ? $this->districtPastors($districts->keys()->all()) : collect();

        // The cards show "N churches" per district row: the churches listed on the period's start.
        $on = $roster['period']->starts_on->toDateString();
        $churchCounts = $districts->keys()->mapWithKeys(fn ($id) => [$id => count(StructureTimeline::churchIds((int) $id, $on))]);
        $movedZones = [];

        $zones = [];
        foreach ($districts as $district) {
            $zoneId = StructureTimeline::zoneOf($district->id, $on) ?? (int) $district->zone_id;
            $zone = (int) $district->zone_id === $zoneId ? $district->zone : ($movedZones[$zoneId] ??= Zone::query()->find($zoneId));
            $zoneKey = 'zone:'.($zone?->id ?? 0);
            $zones[$zoneKey] ??= $this->node($zoneKey, $zone?->name, $zone?->sort ?? 9999) + [
                'code' => $zone?->code,
                'type' => $zone?->type,
                'expected' => 0, 'submitted' => 0, 'on_time' => 0, 'late' => 0, 'missing' => 0, 'not_due' => 0,
            ];

            $subs = $byDistrict->get($district->id, collect());
            $primary = $subs->sortByDesc(fn (Submission $s) => match ($s->status) {
                'submitted' => 2, 'returned' => 1, default => 0,
            })->first();
            $status = $primary === null ? ($pastDue ? 'missing' : 'not_due') : self::rosterStatus($primary);

            if ($rosterDistricts->has($district->id)) {
                $zones[$zoneKey]['expected']++;
                if ($status === 'on_time' || $status === 'late') {
                    $zones[$zoneKey][$status]++;
                }
            }

            $zones[$zoneKey]['children'][] = [
                ...$this->node('district:'.$district->id, $district->name, 0),
                'count' => $subs->count(),
                'church_count' => (int) ($churchCounts[$district->id] ?? 0),
                'missing' => $primary === null && $pastDue,
                'status' => $status,
                'due_on' => $dueOn,
                'pastors' => $pastors->get($district->id, collect())->map(fn ($p) => [
                    'name' => $p['name'], 'phone' => $p['phone'], 'email' => $p['email'],
                ])->values()->all(),
                'reference' => $primary?->reference_no,
                'submitted_at' => $primary?->submitted_at?->toIso8601String(),
                'submission_id' => $primary?->id,
                'can' => ['church_figures' => $figures->seesAny((int) $district->id)],
                'submissions' => $subs->map(fn (Submission $s) => $this->present($s, false, $seeContacts, $pastors))->values()->all(),
            ];
        }

        // Counts describe the whole zone; the status/late filters only trim the rows shown.
        $keep = self::rosterStatusFilter($filters);
        $summary = ['form' => $form->key, 'period_id' => $roster['period']->id, 'due_on' => $dueOn,
            'expected' => 0, 'submitted' => 0, 'on_time' => 0, 'late' => 0, 'missing' => 0, 'not_due' => 0];
        $total = 0;
        foreach ($zones as $key => &$zoneNode) {
            $zoneNode['submitted'] = $zoneNode['on_time'] + $zoneNode['late'];
            $unsent = $zoneNode['expected'] - $zoneNode['submitted'];
            $zoneNode['missing'] = $pastDue ? $unsent : 0;
            $zoneNode['not_due'] = $pastDue ? 0 : $unsent;
            foreach (['expected', 'submitted', 'on_time', 'late', 'missing', 'not_due'] as $k) {
                $summary[$k] += $zoneNode[$k];
            }
            $zoneNode['children'] = array_values(array_filter($zoneNode['children'], fn (array $d) => $keep($d['status'])));
            $zoneNode['count'] = array_sum(array_column($zoneNode['children'], 'count'));
            $total += $zoneNode['count'];
            if ($zoneNode['children'] === []) {
                unset($zones[$key]);
            }
        }
        unset($zoneNode);

        $groups = $this->sortNodes(array_values($zones));
        if ($byDepartment && $groups !== []) {
            $dept = $form->department;
            $groups = [[
                ...$this->node('dept:'.($dept?->id ?? 0), $dept?->name, $dept?->sort ?? 9999),
                'count' => $total,
                'children' => $groups,
            ]];
        }

        return response()->json(['groups' => $groups, 'total' => $total, 'roster' => $summary, 'meta' => $meta]);
    }

    /** A district's roster state; lateness is exactly the list's (is_late, set on submit). */
    private static function rosterStatus(Submission $s): string
    {
        return match ($s->status) {
            'submitted' => $s->is_late ? 'late' : 'on_time',
            'returned' => 'returned',
            default => 'draft',
        };
    }

    /** The status/late filters as a predicate over roster node statuses. */
    private static function rosterStatusFilter(array $filters): \Closure
    {
        $statuses = ReportScope::statusList($filters['status'] ?? null);
        $late = array_key_exists('late', $filters) && $filters['late'] !== null
            ? filter_var($filters['late'], FILTER_VALIDATE_BOOLEAN) : null;

        return function (string $node) use ($statuses, $late): bool {
            // L183: a node passes when it matches any status of the list.
            $statusOk = $statuses === [] || collect($statuses)->contains(fn (string $status) => match ($status) {
                'submitted' => $node === 'on_time' || $node === 'late',
                default => $node === $status,
            });
            $lateOk = $late === null || ($late ? $node === 'late' : $node !== 'late');

            return $statusOk && $lateOk;
        };
    }

    /** @return array<string, mixed> */
    private function node(string $key, ?string $label, int $sort): array
    {
        return ['key' => $key, 'label' => $label, 'sort' => $sort, 'count' => 0, 'children' => [], 'submissions' => []];
    }

    private function sortNodes(array $nodes): array
    {
        usort($nodes, fn (array $a, array $b) => [$a['sort'], $a['label'] ?? ''] <=> [$b['sort'], $b['label'] ?? '']);
        foreach ($nodes as &$node) {
            $node['children'] = $this->sortNodes($node['children']);
        }

        return $nodes;
    }

    /**
     * GET submissions/roster (L199): the department's reports across its forms for one window,
     * zone or station › district › form (API_CONTRACT.md "Phase 7").
     */
    public function roster(Request $request): JsonResponse
    {
        [$input, $window, $zone, $statuses] = self::rosterQuery($request);

        return response()->json(RosterAcrossForms::build($request->user(), $input, $window, $zone, $statuses));
    }

    /**
     * The roster's query (L199, L225), shared with its Excel export: the filters, the window, the
     * zone and the statuses kept. An officer (`reports.view.all`) may give neither a unit nor a
     * department and gets every readable form (L225.1); anyone else must choose.
     *
     * @return array{0: array<string, mixed>, 1: array{kind: string, from: string, to: string, label: string}, 2: ?Zone, 3: list<string>}
     */
    public static function rosterQuery(Request $request): array
    {
        $statuses = implode('|', RosterAcrossForms::STATUSES);
        $input = $request->validate([
            ...self::UNIT_QUARTER_RULES,
            'department' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'zone' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:100', 'regex:/^('.$statuses.')(,('.$statuses.'))*$/'],
            // L231.8: one form, which must be readable (published or retired, L145).
            'form' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
        ]);
        if (empty($input['unit']) && empty($input['department']) && ! $request->user()->hasPermissionTo('reports.view.all')) {
            throw ValidationException::withMessages(['unit' => __('cuc.errors.roster_needs_unit')]);
        }
        if (isset($input['form']) && ! Form::query()->readable()->where('key', $input['form'])->exists()) {
            throw AppException::notFound();
        }
        self::rejectMonthWithQuarter($request);
        $zone = isset($input['zone']) ? Zone::query()->findOrFail((int) $input['zone']) : null;

        return [$input, self::window($request), $zone, ReportScope::statusList($input['status'] ?? null)];
    }

    /**
     * The roster's window: the month, else the quarter, else the calendar year, else the calendar
     * quarter holding today (conference time).
     *
     * @return array{kind: string, from: string, to: string, label: string}
     */
    private static function window(Request $request): array
    {
        if ($request->filled('month')) {
            $first = CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month'));

            return ['kind' => 'month', 'from' => $first->toDateString(), 'to' => $first->endOfMonth()->toDateString(), 'label' => $first->format('Y-m')];
        }
        if ($request->filled('year') && ! $request->filled('quarter')) {
            $year = (int) $request->query('year');

            return ['kind' => 'year', 'from' => "{$year}-01-01", 'to' => "{$year}-12-31", 'label' => (string) $year];
        }
        $quarter = (string) ($request->query('quarter') ?: (function () use ($request) {
            $today = CarbonImmutable::parse(ConferenceClock::today((int) $request->user()->conference_id));

            return $today->year.'-Q'.(intdiv($today->month - 1, 3) + 1);
        })());
        [$from, $to] = ReportScope::quarterSpan($quarter);

        return ['kind' => 'quarter', 'from' => $from, 'to' => $to, 'label' => $quarter];
    }

    /** The caller's own submissions, newest first — the My Forms / My Data list. */
    /**
     * GET sign-offs/pending (L175, D3, D24): the sent treasury reports of the churches of the caller's
     * pastorate districts that wait for the pastor's confirmation, oldest first. A return clears the
     * confirmation and takes the report off until it is sent again; an edit brings it back.
     */
    public function pendingSignOffs(Request $request): JsonResponse
    {
        $user = $request->user();

        return $user->withPostingMemo(function () use ($user) {
            $districtIds = $user->currentDistrictIds();
            if ($districtIds->isEmpty()) {
                return response()->json(['data' => []]);
            }
            $submissions = ReportScope::submissionsQuery($user)
                ->with(['form.department', 'form.audiences', 'period', 'district.zone', 'zone', 'church', 'lastEditor:id,name', 'submitter:id,name'])
                ->where('status', 'submitted')->where('subject_type', 'church')
                ->whereIn('district_id', $districtIds)
                ->whereHas('form', fn (Builder $f) => $f->where('requires_sign_off', true))
                ->whereDoesntHave('signoffs', fn (Builder $s) => $s->where('side', SignOffService::PASTOR)->whereNull('cleared_at'))
                ->orderBy('submitted_at')->orderBy('id')
                ->limit(200)->get();
            $this->rowExtras = $this->rowExtras($submissions);
            $signOffs = SignOffService::summaries($submissions);

            return response()->json(['data' => $submissions
                ->map(fn (Submission $s) => $this->present($s) + ['sign_off' => $signOffs[$s->id]])->values()]);
        });
    }

    public function mine(Request $request): JsonResponse
    {
        $subject = $request->user()->postings()->activePastorate()->first();
        $query = Submission::query()
            ->with(['form.department', 'period', 'district.zone', 'zone', 'church', 'lastEditor:id,name', 'submitter:id,name'])
            ->orderByDesc('updated_at')
            ->limit(100);
        if ($subject) {
            $query->where('district_id', $subject->district_id);
        } else {
            $query->where('submitted_by', $request->user()->id);
        }

        return $request->user()->withPostingMemo(function () use ($query) {
            $submissions = $query->get();
            $this->rowExtras = $this->rowExtras($submissions);

            return response()->json(['data' => $submissions->map(fn (Submission $s) => $this->present($s))->values()]);
        });
    }

    public function show(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);
        // L318, L320.3: the offline store's read is not an opening: no receipt, its own audit context.
        $forStore = $request->query('for') === 'offline';
        // D75: opening a sent report marks it received for the opener's receiving units. Officers
        // and viewers outside a recipient unit never count (receivingUnitsOf is empty for them);
        // interventions read through InterventionService and never reach this.
        if (! $forStore) {
            ReceiptService::autoOnOpen($submission, $request->user());
        }
        $submission->refresh();

        $lastEdit = DraftFieldEdit::where('submission_id', $submission->id)
            ->with('user:id,name')
            ->latest('edited_at')
            ->first();

        // G1 (D2): a report whose giving this caller sees is never revalidated: every opening is a
        // 200 and writes its giving.view row, and the answer carries no ETag (NoStoreGiving).
        $showsGiving = GivingAccess::givingSections($submission->formVersion->definition) !== []
            && GivingAccess::canViewSubmission($request->user(), $submission);
        $etag = '"sub-'.$submission->id.'-v'.$submission->answers_version.'-'.($lastEdit?->id ?? 0).'-'.$submission->status.'-e'.$submission->edit_count.'-r'.($submission->received_at?->timestamp ?? 0).'"';
        if (! $showsGiving && $request->headers->get('If-None-Match') === $etag) {
            return response()->json(null, 304)->setEtag($etag);
        }

        $payload = $this->present($submission, true);
        if ($showsGiving) {
            // L318 (L220.4): the offline store's read is recorded as one; the parameter changes only the context.
            GivingAccess::record($request->user(), $submission, $forStore ? 'offline_store' : 'submission.show');
        }
        $payload['last_edit'] = $lastEdit ? [
            'user_name' => $lastEdit->user?->name,
            'at' => $lastEdit->edited_at->toIso8601String(),
        ] : null;
        $payload['recipients'] = $this->recipients($submission);
        $response = response()->json(['submission' => $payload]);

        return $showsGiving ? $response : $response->setEtag($etag);
    }

    /**
     * An action's answer: the report with its answers. When they show members' giving to this
     * caller (D2), that is a read of it, audited as `giving.view` with the action as context (L193).
     * An autosave writes at most one such row per user and report in 30 minutes.
     */
    /** @param  array<string, mixed>  $extra  keys added to the report's object (the save's `dropped_rows`, L334) */
    private function withAnswers(Request $request, Submission $submission, string $context, array $extra = []): JsonResponse
    {
        $payload = $this->present($submission, true) + $extra;
        $user = $request->user();
        if (GivingAccess::givingSections($submission->formVersion->definition) !== []
            && GivingAccess::canViewSubmission($user, $submission)) {
            // The autosave's 30-minute dedupe skips the row, never the no-store answer (G1).
            $context === 'save' && $this->givingReadSince($user, $submission, 'save', now()->subMinutes(30))
                ? GivingAccess::shown()
                : GivingAccess::record($user, $submission, $context);
        }

        return response()->json(['submission' => $payload]);
    }

    private function givingReadSince(User $user, Submission $submission, string $context, \DateTimeInterface $since): bool
    {
        return AuditLog::query()->where('conference_id', $submission->conference_id)->where('action', 'giving.view')->where('user_id', $user->id)
            ->where('subject_type', 'submission')->where('subject_id', (string) $submission->id)
            ->where('meta->context', $context)->where('created_at', '>=', $since)->exists();
    }

    private function canView(Request $request, Submission $submission): void
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $submission), 403, __('cuc.errors.report_outside_scope'));
    }

    /** "Who receives this report": the owner, the recipient units (Sent to), the officers and the zone leader. */
    private function recipients(Submission $s): array
    {
        $out = [];
        if ($s->form->department) {
            $out[] = ['label' => $s->form->department->name, 'tag' => 'owner'];
        }
        $units = Department::query()->whereIn('id', RecipientResolver::recipientUnitIds($s->form))
            ->where('id', '!=', $s->form->department_id ?? 0)->orderBy('sort')->pluck('name');
        foreach ($units as $name) {
            $out[] = ['label' => $name, 'tag' => 'recipient'];
        }
        $out[] = ['label' => 'President, Executive Secretary, Executive Treasurer', 'tag' => 'view'];
        $zone = $s->district?->zone ?? $s->zone;
        if ($zone) {
            $leader = User::query()->where('status', 'approved')
                ->whereHas('postings', fn ($q) => $q->current()->where('post_type', Posting::TYPE_ZONE)->where('zone_id', $zone->id))
                ->value('name');
            $out[] = ['label' => $zone->name.' leader'.($leader ? ': '.$leader : ''), 'tag' => 'view'];
        }

        return $out;
    }

    private function canFill(Request $request, Submission $submission): void
    {
        abort_unless(Gate::forUser($request->user())->allows('fill', $submission), 403, 'This report belongs to another district.');
    }

    /** One grouped query for the pastors of every district on the page. */
    private function districtPastors(array $districtIds): Collection
    {
        if ($districtIds === []) {
            return collect();
        }

        return User::query()
            ->where('status', 'approved')
            ->whereHas('postings', fn ($q) => $q->activePastorate()->whereIn('district_id', $districtIds))
            ->with(['postings' => fn ($q) => $q->activePastorate()->whereIn('district_id', $districtIds)])
            ->get()
            ->flatMap(fn (User $u) => $u->postings->map(fn ($p) => [
                'district_id' => $p->district_id,
                'name' => $u->name,
                'phone' => $u->phone,
                'email' => $u->email,
            ]))
            ->groupBy('district_id');
    }

    /** @return array<string, mixed> */
    private function present(Submission $s, bool $withAnswers = false, bool $withContacts = false, ?Collection $pastors = null): array
    {
        $out = [
            'id' => $s->id,
            'reference_no' => $s->reference_no,
            'form' => ['key' => $s->form->key, 'title' => $s->form->name, 'display_name' => $s->form->displayName()],
            'form_key' => $s->form->key,
            'form_name' => $s->form->name,
            'period' => $s->period ? [
                'id' => $s->period->id,
                'label' => $s->period->label,
                'due_on' => $s->form->dueOn($s->period)->toDateString(),
                // L183: the app never parses a label.
                'starts_on' => $s->period->starts_on->toDateString(),
                'ends_on' => $s->period->ends_on->toDateString(),
            ] : null,
            'district' => $s->district?->name,
            'district_id' => $s->district_id,
            'zone_id' => $s->zone_id,
            'zone' => $s->district?->zone?->name ?? $s->zone?->name,
            'department' => $s->form->department ? [
                'id' => $s->form->department->id,
                'key' => $s->form->department->key,
                'name' => $s->form->department->name,
                'kind' => $s->form->department->kind,
            ] : null,
            'status' => $s->status,
            'display_status' => ReportScope::displayStatus($s),
            'completeness_pct' => (float) $s->completeness_pct,
            'is_late' => $s->is_late,
            'submitted_at' => $s->submitted_at?->toIso8601String(),
            'received_at' => $s->received_at?->toIso8601String(),
            'answers_version' => $s->answers_version,
            'church_id' => $s->church_id,
            'church' => $s->church?->name,
            'subject' => [
                'type' => $s->subject_type,
                'district' => $s->district ? ['id' => $s->district->id, 'name' => $s->district->name] : null,
                'zone' => ($z = $s->zone ?? $s->district?->zone) ? ['id' => $z->id, 'name' => $z->name] : null,
                'church' => $s->church ? ['id' => $s->church->id, 'name' => $s->church->name] : null,
            ],
            'edited' => $s->edit_count > 0 ? [
                'count' => $s->edit_count,
                'at' => $s->last_edited_at?->toIso8601String(),
                'by' => $s->lastEditor ? ['id' => $s->lastEditor->id, 'name' => $s->lastEditor->name] : null,
            ] : null,
        ];
        $out += $this->rowState($s);
        if ($withContacts && $s->district_id) {
            $out['pastors'] = $pastors ? $pastors->get($s->district_id, collect())->map(fn ($p) => [
                'name' => $p['name'], 'phone' => $p['phone'], 'email' => $p['email'],
            ])->values()->all() : [];
        }
        if ($withAnswers) {
            [$definition, $answers] = SectionVisibility::filter(
                $s->formVersion->definition, $s->answers ?? [], request()->user(), $s);
            $out['answers'] = $answers;
            // L190: the stored "not applicable" marks, for the sections this viewer sees.
            $visibleSections = array_column($definition['sections'] ?? [], 'key');
            $fullDefinition = new Definition($s->formVersion->definition);
            $out['na_flags'] = (object) array_filter($s->na_flags ?? [],
                fn ($v, $k) => $v === true && in_array(NaFlags::sectionOf($fullDefinition, (string) $k), $visibleSections, true),
                ARRAY_FILTER_USE_BOTH);
            // D45, L146: the version the report is on, and the move to it with the new fields.
            $out['form_version'] = $s->formVersion->version;
            $out['version_moved'] = VersionMove::summary($s->answers ?? []);
            // Saved form-label translations are an overlay on read (L11); the version never changes.
            $out['definition'] = LabelTokens::apply(FormLabels::overlay($definition, $s->form->key, (int) $s->conference_id), $s->period);
            // L135: what the print fills into the auto fields, so the fill screen shows the same.
            $out['auto_values'] = (object) PaperData::autoValues($s, $definition);
            $visibleKeys = array_column($definition['sections'] ?? [], 'key');
            $out['attachments'] = $s->attachments
                ->filter(fn ($a) => SectionVisibility::canSeeAttachment(request()->user(), $s, (string) $a->field_key, $visibleKeys))
                ->map(fn ($a) => [
                    'id' => $a->id,
                    'field_key' => $a->field_key,
                    'mime' => $a->mime,
                    'size' => $a->size,
                    // Phase 11 (L305.2): a deposit slip's banking date and amount (null on other files).
                    'banking_date' => $a->banking_date?->toDateString(),
                    'amount' => $a->amount === null ? null : (string) $a->amount,
                    'currency' => $a->amount === null ? null : $a->currency_code,
                ])->values()->all();
            $user = request()->user();
            $person = fn (?User $u, $at) => $u ? ['by' => ['id' => $u->id, 'name' => $u->name], 'at' => $at?->toIso8601String()] : null;
            $out['first_sent'] = $person($s->firstSubmitter, $s->first_submitted_at);
            $out['sent'] = $person($s->submitter, $s->submitted_at);
            // L123: who received it, for the Details view and the print's receiver sign-off.
            $out['received_by'] = $s->received_by && $s->receiver ? ['id' => $s->receiver->id, 'name' => $s->receiver->name] : null;
            $out['contributors'] = DraftFieldEdit::query()->where('submission_id', $s->id)->with('user:id,name')->get()
                ->pluck('user')->filter()->unique('id')->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all();
            $out['edit_window_ends_at'] = $s->edit_window_ends_at?->toIso8601String();
            // Phase 11 (L307.4): the figures filled from the final weekly totals, with their weeks;
            // L319.3: only those of the sections this viewer is routed.
            $filledAnswers = null;
            $filled = [];
            if (RollupFill::has((array) ($s->formVersion?->definition ?? []))) {
                [$filledAnswers, $marker] = RollupFill::apply($s, (array) $s->formVersion->definition, (array) ($s->answers ?? []));
                $filled = array_filter($marker, fn ($path) => in_array(explode('.', (string) $path)[0], $visibleKeys, true), ARRAY_FILTER_USE_KEY);
                $out['rollups'] = (object) $filled;
            }
            // L174, L186: each church's status by the server's rule, for the sections this viewer sees
            // (L319.8: a figure the weekly reports fill counts as held).
            $out['church_rows'] = SubmissionService::churchRows($s, $visibleKeys, $filledAnswers);
            $out['sign_off'] = SignOffService::summary($s);
            // L316.3.1: a church whose figures come from its weekly reports says so, with its Sabbaths.
            $out['church_rows'] = RollupFill::churchSources($s, $out['church_rows'], $filled);
            $out['receipts'] = ReceiptService::summary($s);
            $isRecipient = RecipientResolver::canActOn($user, $s);
            $sent = $s->status === 'submitted';
            // L315.4: nothing reopens an audited period, so neither a return nor a confirmation is offered.
            $closed = ($out['sign_off']['audited'] ?? null) !== null;
            // L316.1.1: a report the pastor has confirmed, or a final one, asks for no confirmation.
            $confirmed = ($out['sign_off']['pastor'] ?? null) !== null || $s->finalised_at !== null;
            // L193: `edit`, `request_edit` and `fill` (final finish 9) are rowState's, from the one helper (editRights).
            $out['can'] = $out['can'] + [
                'return' => ! $closed && self::mayReturn($user, $s, evenIfAudited: true),
                'receive' => $sent && $isRecipient && $user->hasPermissionTo('reports.mark_received'),
                'waive' => $isRecipient && $user->hasPermissionTo('reports.waive'),
                'sign_off' => $sent && ! $closed && ! $confirmed && $s->form->requires_sign_off && $user->hasPermissionTo('reports.sign_off')
                    && $s->district_id !== null && $user->currentDistrictIds()->contains((int) $s->district_id),
                'review' => $sent && $isRecipient,
            ];
        }

        return $out;
    }

    /**
     * The list keys of a report (L176): its edit window, what the caller may do about editing it,
     * its latest edit request, who sent it and who filled it (D24, D26, D35).
     *
     * @return array<string, mixed>
     */
    private function rowState(Submission $s): array
    {
        $extras = $this->rowExtras[$s->id] ?? $this->rowExtras([$s])[$s->id];
        $requests = $extras['requests'];
        $latest = $requests->sortByDesc('id')->first();

        return [
            'edit_window_ends_at' => $s->edit_window_ends_at?->toIso8601String(),
            'can' => self::editRights(request()->user(), $s, $requests, $extras['audited'] ?? false),
            'edit_request' => $latest === null ? null : [
                // L184: pending, granted or refused; a grant whose grant_ends_at has passed no longer opens editing.
                'status' => $latest->status,
                'requested_at' => $latest->created_at?->toIso8601String(),
                'grant_ends_at' => $latest->grant_ends_at?->toIso8601String(),
            ],
            'sent' => $s->submitted_by !== null && $s->submitter !== null
                ? ['by' => ['id' => $s->submitter->id, 'name' => $s->submitter->name], 'at' => $s->submitted_at?->toIso8601String()]
                : null,
            'filled_by' => $extras['filled_by'],
            // L322.2: a treasury week of an audited period says so, by My Forms' rule (L319.2).
            'closed' => ($extras['audited'] ?? false) ? 'period_audited' : null,
        ];
    }

    /**
     * What the caller may do about editing a report, for list rows and the full payload alike
     * (L193): `edit` inside the window or a live grant; `request_edit` after the window, with no
     * live grant and no request still pending; `fill` while it is a draft or returned (final finish 9).
     *
     * @param  Collection<int, EditRequest>  $requests  the report's edit requests
     * @return array{edit: bool, request_edit: bool, fill: bool}
     */
    private static function editRights(User $user, Submission $s, Collection $requests, bool $audited = false): array
    {
        // L319.1: nothing reopens an audited period, so neither an edit nor a request is offered.
        $fills = ! $audited && $s->status === 'submitted' && ReportScope::canFillSubmission($user, $s);
        $grant = $requests->contains(fn (EditRequest $r) => $r->isLiveGrant());
        $pending = $requests->contains(fn (EditRequest $r) => $r->status === 'pending');

        return [
            'edit' => $fills && $user->hasPermissionTo('reports.edit_submitted') && ($s->editWindowOpen() || $grant),
            'request_edit' => $fills && ! $s->editWindowOpen() && ! $grant && ! $pending && $user->hasPermissionTo('reports.request_edit'),
            // Final finish 9 (G1): the save's own rule (PUT /submissions/{id}): a draft or a returned
            // report the caller fills, in no audited period. A reader gets a read-only fill screen.
            'fill' => ! $audited && in_array($s->status, ['draft', 'returned'], true) && ReportScope::canFillSubmission($user, $s),
        ];
    }

    /**
     * Edit requests and fillers of many reports in two queries.
     *
     * @param  iterable<Submission>  $submissions
     * @return array<int, array{requests: Collection, filled_by: list<array{id: int, name: string}>}>
     */
    private function rowExtras(iterable $submissions): array
    {
        $ids = collect($submissions)->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $requests = EditRequest::query()->whereIn('submission_id', $ids)->orderBy('id')
            ->get(['id', 'submission_id', 'status', 'created_at', 'grant_ends_at'])->groupBy('submission_id');
        $fillers = DraftFieldEdit::query()->whereIn('draft_field_edits.submission_id', $ids)
            ->join('users', 'users.id', '=', 'draft_field_edits.user_id')
            ->select('draft_field_edits.submission_id', 'users.id as user_id', 'users.name')
            ->selectRaw('min(draft_field_edits.id) as first_edit')
            ->groupBy('draft_field_edits.submission_id', 'users.id', 'users.name')
            ->orderBy('first_edit')
            ->toBase()->get()->groupBy('submission_id');
        $audited = SignOffRequirements::auditedIds($submissions);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [
                'audited' => isset($audited[(int) $id]),
                'requests' => $requests->get($id, collect()),
                'filled_by' => $fillers->get($id, collect())->map(fn ($f) => ['id' => (int) $f->user_id, 'name' => (string) $f->name])->values()->all(),
            ];
        }

        return $out;
    }
}
