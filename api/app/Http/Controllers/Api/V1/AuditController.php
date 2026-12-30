<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\AuditedPeriod;
use App\Models\AuditFinding;
use App\Models\AuditorAssignment;
use App\Models\Church;
use App\Models\District;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\ReportScope;
use App\Services\Treasury\AuditorAssignments;
use App\Services\Treasury\AuditWork;
use App\Services\Treasury\TreasuryAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Phase 11 (L310, D51): auditor assignments, findings and audited periods. */
class AuditController extends Controller
{
    /** What a mark's answer reads (L310.5, L342.1). */
    private const MARK_RELATIONS = ['auditor:id,name', 'period', 'approver:id,name', 'returner:id,name'];

    /** A mark's relations; its church even when removed since (L347 F6), so the row still names it. */
    private static function markRelations(): array
    {
        return [...self::MARK_RELATIONS, 'church' => fn ($q) => $q->withTrashed()->with(['district' => fn ($d) => $d->withTrashed()])];
    }

    public function assignments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user' => ['nullable', 'integer'], 'church' => ['nullable', 'integer'], 'district' => ['nullable', 'integer'],
            'active' => ['nullable', 'boolean'],
            'status' => ['nullable', Rule::in([AuditorAssignment::PENDING, AuditorAssignment::CONFIRMED, AuditorAssignment::DECLINED, AuditorAssignment::LAPSED, AuditorAssignment::CANCELLED])],
        ]);
        AuditorAssignments::lapse((int) $request->user()->conference_id);

        return response()->json(['data' => AuditorAssignments::list($data)->map(fn (AuditorAssignment $a) => AuditorAssignments::present($a))->values()]);
    }

    public function assign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'church_id' => ['required_without:district_id', 'prohibits:district_id', 'nullable', 'integer'],
            'district_id' => ['required_without:church_id', 'nullable', 'integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);
        $assignment = AuditorAssignments::assign($request->user(), $data);

        return response()->json(['assignment' => AuditorAssignments::present($assignment->fresh(['auditor:id,name', 'church', 'district', 'assigner:id,name', 'confirmer:id,name']))], 201);
    }

    public function confirmAssignment(Request $request, int $id): JsonResponse
    {
        return response()->json(['assignment' => AuditorAssignments::present(AuditorAssignments::confirm($id, $request->user()))]);
    }

    public function declineAssignment(Request $request, int $id): JsonResponse
    {
        return response()->json(['assignment' => AuditorAssignments::present(AuditorAssignments::decline($id, $request->user()))]);
    }

    public function endAssignment(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['ends_on' => ['required', 'date_format:Y-m-d']]);
        $assignment = AuditorAssignments::end($request->user(), $id, (string) $data['ends_on']);

        return response()->json(['assignment' => AuditorAssignments::present($assignment->fresh(['auditor:id,name', 'church', 'district', 'assigner:id,name', 'confirmer:id,name', 'ender:id,name']))]);
    }

    public function raise(Request $request, Submission $submission): JsonResponse
    {
        abort_unless(ReportScope::canView($request->user(), $submission), 403);
        $data = $request->validate([
            'note' => ['required', 'string', 'min:2', 'max:5000'],
            // L336.8: a repeating row by its 0-based place or by its id (`~k3x9m2p7qa`).
            'path' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9_]+(\.([a-z0-9_]+|~[a-z0-9]{10})){0,4}$/'],
            'correction' => ['nullable', 'array'],
            'correction.path' => ['required_with:correction', 'string', 'max:200', 'regex:/^[a-z0-9_]+(\.([a-z0-9_]+|~[a-z0-9]{10})){1,4}$/'],
            'correction.value' => ['present_with:correction'],
            // L337.7: the value the auditor saw; when sent, a cell that holds another is 409 correction_stale.
            'correction.old' => ['sometimes', 'nullable'],
        ]);
        $finding = AuditWork::raise($request->user(), $submission, $data);

        return response()->json(['finding' => AuditWork::presentAll([$finding->load(['church', 'raiser:id,name', 'submission.formVersion'])], $request->user())[0]], 201);
    }

    public function submissionFindings(Request $request, Submission $submission): JsonResponse
    {
        abort_unless(ReportScope::canView($request->user(), $submission), 403);
        $list = AuditWork::visibleTo($request->user(), ['submission_id' => $submission->id]);

        return response()->json(['data' => AuditWork::presentAll($list, $request->user())]);
    }

    public function findings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in([AuditFinding::OPEN, AuditFinding::ACCEPTED, AuditFinding::DISPUTED, AuditFinding::CLOSED])],
            'church' => ['nullable', 'integer'], 'district' => ['nullable', 'integer'],
        ]);
        $list = AuditWork::visibleTo($request->user(), $data);

        return response()->json(['data' => AuditWork::presentAll($list, $request->user())]);
    }

    public function answer(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['response' => ['required', Rule::in(['accept', 'dispute'])], 'note' => ['required', 'string', 'min:2', 'max:5000']]);
        $finding = AuditWork::answer($request->user(), AuditFinding::query()->findOrFail($id), (string) $data['response'], (string) $data['note']);

        return response()->json(['finding' => AuditWork::presentAll([$finding->fresh(['church', 'raiser:id,name', 'answerer:id,name', 'submission.formVersion'])], $request->user())[0]]);
    }

    public function confirm(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        $finding = AuditWork::confirm($request->user(), AuditFinding::query()->findOrFail($id), $data['note'] ?? null);

        return response()->json(['finding' => AuditWork::presentAll([$finding->fresh(['church', 'raiser:id,name', 'answerer:id,name', 'confirmer:id,name', 'submission.formVersion'])], $request->user())[0]]);
    }

    public function markPeriod(Request $request): JsonResponse
    {
        $data = $request->validate([
            'church_id' => ['required', 'integer'], 'period_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $mark = AuditWork::markPeriod($request->user(), Church::query()->findOrFail((int) $data['church_id']),
            Period::query()->findOrFail((int) $data['period_id']), $data['note'] ?? null);

        return response()->json(['audited_period' => $this->period($mark->load(self::markRelations()), $request->user())], 201);
    }

    /** L342.1: the Executive Treasurer approves an awaiting mark (final from then on). */
    public function approvePeriod(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $mark = AuditWork::approvePeriod($request->user(), $id, $data['note'] ?? null);

        return response()->json(['audited_period' => $this->period($mark->load(self::markRelations()), $request->user())]);
    }

    /** L342.1: the Executive Treasurer returns an awaiting mark with a reason; its lock is lifted. */
    public function returnPeriod(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:1000']]);
        $mark = AuditWork::returnPeriod($request->user(), $id, (string) $data['reason']);

        return response()->json(['audited_period' => $this->period($mark->load(self::markRelations()), $request->user())]);
    }

    /**
     * A church's marks (its auditor, its D2 readers, the workspace), or, without `church`, the
     * conference's for the Executive Treasurer and the workspace (L342.1), paged with the oldest
     * awaiting mark first. `status` keeps the live marks unless it names `returned`.
     */
    public function periods(Request $request): JsonResponse
    {
        $data = $request->validate([
            'church' => ['nullable', 'integer'], 'district' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'regex:/^(awaiting|approved|returned)(,(awaiting|approved|returned))*$/'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $user = $request->user();
        $statuses = isset($data['status']) ? array_values(array_unique(explode(',', (string) $data['status']))) : [AuditedPeriod::AWAITING, AuditedPeriod::APPROVED];
        $query = AuditedPeriod::query()->with(self::markRelations())->whereIn('status', $statuses)
            ->when(in_array(AuditedPeriod::RETURNED, $statuses, true), fn ($q) => $q->withTrashed());

        if (isset($data['church'])) {
            $church = Church::query()->findOrFail((int) $data['church']);
            abort_unless(TreasuryAccess::isAuditorOf($user, (int) $church->id) || TreasuryAccess::readsGiving($user, $church) || $user->can('treasury.workspace'), 403);
            $marks = $query->where('church_id', $church->id)->orderByDesc('starts_on')->orderByDesc('id')->get();

            return response()->json(['data' => $marks->map(fn (AuditedPeriod $m) => $this->period($m, $user))->values(), 'meta' => ['total' => $marks->count()]]);
        }
        if (! $user->can('audit.periods.approve') && ! $user->can('treasury.workspace')) {
            throw AppException::invalid('validation_failed', 'church');
        }
        if (isset($data['district'])) {
            $district = District::query()->findOrFail((int) $data['district']);
            $query->whereIn('church_id', Church::withTrashed()->where('district_id', $district->id)->select('id'));
        }
        $page = $query->orderByRaw("case when status = 'awaiting' then 0 else 1 end")
            ->orderByRaw("case when status = 'awaiting' then audited_at end asc")
            ->orderByDesc('audited_at')->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 50), ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json([
            'data' => collect($page->items())->map(fn (AuditedPeriod $m) => $this->period($m, $user))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** @return array<string, mixed> the mark (L310.5), its state and the caller's actions (L342.1) */
    private function period(AuditedPeriod $m, User $user): array
    {
        $person = fn (?User $u) => $u === null ? null : ['id' => $u->id, 'name' => $u->name];
        $status = (string) ($m->status ?? AuditedPeriod::AWAITING);
        $decides = $status === AuditedPeriod::AWAITING && ! $m->trashed() && $user->hasPermissionTo('audit.periods.approve');

        return [
            'id' => $m->id, 'church_id' => $m->church_id,
            'church' => $m->church ? ['id' => $m->church->id, 'name' => $m->church->name] : null,
            'district' => $m->church?->district ? ['id' => $m->church->district->id, 'name' => $m->church->district->name] : null,
            'period' => $m->period ? ['id' => $m->period->id, 'label' => $m->period->label] : null,
            'starts_on' => $m->starts_on?->toDateString(), 'ends_on' => $m->ends_on?->toDateString(),
            'by' => $person($m->auditor),
            'at' => $m->audited_at?->toIso8601String(), 'note' => $m->note,
            'status' => $status,
            'approved' => $m->approved_at === null ? null : ['by' => $person($m->approver), 'at' => $m->approved_at->toIso8601String(), 'note' => $m->approve_note],
            'returned' => $m->returned_at === null ? null : ['by' => $person($m->returner), 'at' => $m->returned_at->toIso8601String(), 'reason' => $m->return_reason],
            'can' => ['approve' => $decides, 'return' => $decides],
        ];
    }
}
