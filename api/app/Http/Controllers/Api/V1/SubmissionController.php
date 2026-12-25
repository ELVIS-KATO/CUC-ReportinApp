<?php

namespace App\Http\Controllers\Api\V1;

use App\Forms\LabelTokens;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\District;
use App\Models\DraftFieldEdit;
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
use App\Services\ReportScope;
use App\Services\SectionVisibility;
use App\Services\SignOffService;
use App\Services\Structure\StructureTimeline;
use App\Services\SubmissionEditService;
use App\Services\SubmissionService;
use App\Services\Translations\FormLabels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SubmissionController extends Controller
{
    /** Get or create the caller's draft for a form and period. */
    public function draft(Request $request, Form $form, Period $period): JsonResponse
    {
        $input = $request->validate(['church_id' => ['nullable', 'integer']]);
        // D70: the version governing the period decides its cycle (a version may change it).
        abort_if(! $form->appliesToPeriod($period), 422, 'That period does not belong to this form’s cycle.');
        $level = $form->versionForPeriod($period)?->subject_level;
        abort_unless(ReportScope::canFill($request->user(), $form, $level), 403);
        $submission = SubmissionService::draft($request->user(), $form, $period, isset($input['church_id']) ? (int) $input['church_id'] : null);

        return response()->json(['submission' => $this->present($submission, true)]);
    }

    /** Save draft answers (autosave). Body: { answers: {...}, na_flags: {...} } */
    public function save(Request $request, Submission $submission): JsonResponse
    {
        $this->canFill($request, $submission);
        $input = $request->validate([
            'answers' => ['required', 'array'],
            'na_flags' => ['nullable', 'array'],
            'changed_paths' => ['nullable', 'array'],
            'changed_paths.*' => ['string', 'regex:/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+){0,3}$/'],
            'base_version' => ['nullable', 'integer', 'min:1'],
            'resolved_paths' => ['nullable', 'array'],
            'resolved_paths.*' => ['string', 'regex:/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+){0,3}$/'],
            // D45: the version number the client filled against (an offline save after a move).
            'form_version' => ['nullable', 'integer', 'min:1'],
        ]);
        $submission = SubmissionService::saveDraft(
            $submission,
            $input['answers'],
            $input['na_flags'] ?? [],
            $request->user(),
            $input['changed_paths'] ?? null,
            isset($input['base_version']) ? (int) $input['base_version'] : null,
            $input['resolved_paths'] ?? null,
            isset($input['form_version']) ? (int) $input['form_version'] : null,
        );

        return response()->json(['submission' => $this->present($submission, true)]);
    }

    /** Submit. Body: { acknowledged_warnings: [...], warning_notes: {...} } */
    public function submit(Request $request, Submission $submission): JsonResponse
    {
        $this->canFill($request, $submission);
        $input = $request->validate([
            'acknowledged_warnings' => ['nullable', 'array'],
            'acknowledged_warnings.*' => ['string'],
            'warning_notes' => ['nullable', 'array'],
        ]);
        $submission = SubmissionService::submit(
            $submission,
            $request->user(),
            $input['acknowledged_warnings'] ?? [],
            $input['warning_notes'] ?? [],
        );

        return response()->json(['submission' => $this->present($submission, true)]);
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
        abort_unless(Gate::forUser($user)->allows('return', $submission), 403);
        $input = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $submission = SubmissionService::returnToAuthor($submission, $user, $input['note']);

        return response()->json(['submission' => $this->present($submission, true)]);
    }

    /** Mark a submitted report received for the caller's receiving unit ("Date received"). */
    public function received(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);
        $submission = SubmissionService::markReceived($submission, $request->user());

        return response()->json(['submission' => $this->present($submission, true)]);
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
            ['form' => $submission->form->name, 'subject' => SubmissionService::subjectName($submission),
                'reference' => (string) $submission->reference_no, 'name' => $user->name, 'note' => $input['note']],
            ['submission_id' => $submission->id, 'note' => $input['note']],
        );

        return response()->json(['submission' => $this->present($submission->refresh(), true)]);
    }

    /** Edit a sent report inside its window or a live grant (D26, D35, D50). */
    public function edit(Request $request, Submission $submission): JsonResponse
    {
        $this->canFill($request, $submission);
        $input = $request->validate([
            'answers' => ['required', 'array'],
            'changed_paths' => ['required', 'array', 'min:1'],
            'changed_paths.*' => ['string', 'regex:/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+){0,3}$/'],
            'note' => ['nullable', 'string', 'max:2000'],
            'base_version' => ['nullable', 'integer', 'min:1'],
            'acknowledged_warnings' => ['nullable', 'array'],
            'acknowledged_warnings.*' => ['string'],
        ]);
        $submission = SubmissionEditService::edit($submission, $request->user(), $input['answers'], $input['changed_paths'],
            $input['note'] ?? null, $input['acknowledged_warnings'] ?? []);

        return response()->json(['submission' => $this->present($submission, true)]);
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

        return response()->json(['submission' => $this->present($submission, true)]);
    }

    /** Return rights: a recipient of the form, or the district pastorate for treasury forms. */
    public static function mayReturn(User $user, Submission $submission): bool
    {
        if (! $user->hasPermissionTo('reports.return') || $submission->status !== 'submitted') {
            return false;
        }

        return RecipientResolver::canActOn($user, $submission)
            || ($submission->form->filler === 'treasury' && $submission->district_id !== null
                && $user->currentDistrictIds()->contains((int) $submission->district_id));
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
    private const ROSTER_STATUSES = ['missing', 'on_time', 'late'];

    /** The submissions this user may view, filtered and paginated (build prompt section 11.2). */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'form' => ['nullable', 'string'],
            'period' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer'],
            'zone' => ['nullable', 'integer'],
            'district' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:draft,submitted,returned,'.implode(',', self::ROSTER_STATUSES)],
            'late' => ['nullable', 'boolean'],
            'grouped' => ['nullable', 'boolean'],
            'group' => ['nullable', 'string', 'in:zone,department'],
            'sort' => ['nullable', 'string', 'in:recent'],
        ]);

        $filters = $request->only(['form', 'period', 'year', 'zone', 'district', 'status', 'late', 'sort']);
        if ($request->boolean('grouped')) {
            return $this->grouped($request, $filters);
        }
        $this->rejectRosterStatus($filters);

        $query = ReportScope::filteredSubmissionsQuery($request->user(), $filters);

        $page = $query->paginate(25);
        $seeContacts = $request->user()->hasPermissionTo('reports.view.all')
            || $request->user()->hasPermissionTo('reports.view.seen_by');
        $pastors = $seeContacts ? $this->districtPastors($page->getCollection()->pluck('district_id')->filter()->unique()->all()) : collect();

        $data = $page->getCollection()->map(fn (Submission $s) => $this->present($s, false, $seeContacts, $pastors))->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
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
        $submissions = ReportScope::filteredSubmissionsQuery($user, $queryFilters)->limit(5000)->get();

        $seeContacts = $user->hasPermissionTo('reports.view.all')
            || $user->hasPermissionTo('reports.view.seen_by');

        if ($roster !== null) {
            return $this->rosterTree($user, $roster, $submissions, $filters, $byDepartment, $seeContacts);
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
            $specs[] = ['key' => 'zone:'.($zone?->id ?? 0), 'label' => $zone?->name, 'sort' => $zone?->sort ?? 9999, 'code' => $zone?->code];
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
                        + (array_key_exists('code', $spec) ? ['code' => $spec['code']] : []);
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
            ->when(! empty($filters['district']), fn (Builder $q) => $q->whereKey((int) $filters['district']));

        return ['form' => $form, 'period' => $period, 'districts' => $districts];
    }

    /** missing/on_time/late only make sense against a roster; elsewhere they are a client error. */
    private function rejectRosterStatus(array $filters): void
    {
        if (in_array($filters['status'] ?? null, self::ROSTER_STATUSES, true)) {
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
    private function rosterTree(User $user, array $roster, Collection $submissions, array $filters, bool $byDepartment, bool $seeContacts): JsonResponse
    {
        $form = $roster['form'];
        $dueOn = $form->dueOn($roster['period'])->toDateString();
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
                'expected' => 0, 'submitted' => 0, 'on_time' => 0, 'late' => 0, 'missing' => 0,
            ];

            $subs = $byDistrict->get($district->id, collect());
            $primary = $subs->sortByDesc(fn (Submission $s) => match ($s->status) {
                'submitted' => 2, 'returned' => 1, default => 0,
            })->first();
            $status = $primary === null ? 'missing' : self::rosterStatus($primary);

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
                'missing' => $primary === null,
                'status' => $status,
                'due_on' => $dueOn,
                'pastors' => $pastors->get($district->id, collect())->map(fn ($p) => [
                    'name' => $p['name'], 'phone' => $p['phone'], 'email' => $p['email'],
                ])->values()->all(),
                'reference' => $primary?->reference_no,
                'submitted_at' => $primary?->submitted_at?->toIso8601String(),
                'submission_id' => $primary?->id,
                'submissions' => $subs->map(fn (Submission $s) => $this->present($s, false, $seeContacts, $pastors))->values()->all(),
            ];
        }

        // Counts describe the whole zone; the status/late filters only trim the rows shown.
        $keep = self::rosterStatusFilter($filters);
        $summary = ['form' => $form->key, 'period_id' => $roster['period']->id, 'due_on' => $dueOn,
            'expected' => 0, 'submitted' => 0, 'on_time' => 0, 'late' => 0, 'missing' => 0];
        $total = 0;
        foreach ($zones as $key => &$zoneNode) {
            $zoneNode['submitted'] = $zoneNode['on_time'] + $zoneNode['late'];
            $zoneNode['missing'] = $zoneNode['expected'] - $zoneNode['submitted'];
            foreach (['expected', 'submitted', 'on_time', 'late', 'missing'] as $k) {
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

        return response()->json(['groups' => $groups, 'total' => $total, 'roster' => $summary]);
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
        $status = $filters['status'] ?? null;
        $late = array_key_exists('late', $filters) && $filters['late'] !== null
            ? filter_var($filters['late'], FILTER_VALIDATE_BOOLEAN) : null;

        return function (string $node) use ($status, $late): bool {
            $statusOk = match ($status) {
                null, '' => true,
                'submitted' => $node === 'on_time' || $node === 'late',
                default => $node === $status,
            };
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

    /** The caller's own submissions, newest first — the My Forms / My Data list. */
    public function mine(Request $request): JsonResponse
    {
        $subject = $request->user()->postings()->activePastorate()->first();
        $query = Submission::query()
            ->with(['form.department', 'period', 'district.zone', 'zone', 'church', 'lastEditor:id,name'])
            ->orderByDesc('updated_at')
            ->limit(100);
        if ($subject) {
            $query->where('district_id', $subject->district_id);
        } else {
            $query->where('submitted_by', $request->user()->id);
        }

        return response()->json(['data' => $query->get()->map(fn (Submission $s) => $this->present($s))->values()]);
    }

    public function show(Request $request, Submission $submission): JsonResponse
    {
        $this->canView($request, $submission);
        // D75: opening a sent report marks it received for the opener's receiving units. Officers
        // and viewers outside a recipient unit never count (receivingUnitsOf is empty for them);
        // interventions read through InterventionService and never reach this.
        ReceiptService::autoOnOpen($submission, $request->user());
        $submission->refresh();

        $lastEdit = DraftFieldEdit::where('submission_id', $submission->id)
            ->with('user:id,name')
            ->latest('edited_at')
            ->first();

        $etag = '"sub-'.$submission->id.'-v'.$submission->answers_version.'-'.($lastEdit?->id ?? 0).'-'.$submission->status.'-e'.$submission->edit_count.'-r'.($submission->received_at?->timestamp ?? 0).'"';
        if ($request->headers->get('If-None-Match') === $etag) {
            return response()->json(null, 304)->setEtag($etag);
        }

        $payload = $this->present($submission, true);
        if (GivingAccess::givingSections($submission->formVersion->definition) !== []
            && GivingAccess::canViewSubmission($request->user(), $submission)) {
            GivingAccess::record($request->user(), $submission, 'submission.show');
        }
        $payload['last_edit'] = $lastEdit ? [
            'user_name' => $lastEdit->user?->name,
            'at' => $lastEdit->edited_at->toIso8601String(),
        ] : null;
        $payload['recipients'] = $this->recipients($submission);

        return response()->json(['submission' => $payload])->setEtag($etag);
    }

    private function canView(Request $request, Submission $submission): void
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $submission), 403, 'This report is outside your scope.');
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
            ] : null,
            'district' => $s->district?->name,
            'district_id' => $s->district_id,
            'zone_id' => $s->zone_id,
            'zone' => $s->district?->zone?->name ?? $s->zone?->name,
            'department' => $s->form->department ? [
                'id' => $s->form->department->id,
                'key' => $s->form->department->key,
                'name' => $s->form->department->name,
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
        if ($withContacts && $s->district_id) {
            $out['pastors'] = $pastors ? $pastors->get($s->district_id, collect())->map(fn ($p) => [
                'name' => $p['name'], 'phone' => $p['phone'], 'email' => $p['email'],
            ])->values()->all() : [];
        }
        if ($withAnswers) {
            [$definition, $answers] = SectionVisibility::filter(
                $s->formVersion->definition, $s->answers ?? [], request()->user(), $s);
            $out['answers'] = $answers;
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
            $out['sign_off'] = SignOffService::summary($s);
            $out['receipts'] = ReceiptService::summary($s);
            $isRecipient = RecipientResolver::canActOn($user, $s);
            $sent = $s->status === 'submitted';
            $out['can'] = [
                'edit' => SubmissionEditService::canEdit($user, $s),
                'request_edit' => $sent && ! $s->editWindowOpen() && $user->hasPermissionTo('reports.request_edit')
                    && ReportScope::canFillSubmission($user, $s) && SubmissionEditService::liveGrant($s) === null,
                'return' => self::mayReturn($user, $s),
                'receive' => $sent && $isRecipient && $user->hasPermissionTo('reports.mark_received'),
                'waive' => $isRecipient && $user->hasPermissionTo('reports.waive'),
                'sign_off' => $sent && $s->form->requires_sign_off && $user->hasPermissionTo('reports.sign_off')
                    && $s->district_id !== null && $user->currentDistrictIds()->contains((int) $s->district_id),
                'review' => $sent && $isRecipient,
            ];
        }

        return $out;
    }
}
