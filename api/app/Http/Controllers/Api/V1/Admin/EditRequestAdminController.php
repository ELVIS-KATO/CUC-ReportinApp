<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\EditRequest;
use App\Services\SubmissionEditService;
use App\Services\SubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** D35: the IT admin decides "ask to edit" requests (edit_requests.decide). Metadata only, no answers. */
class EditRequestAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['status' => ['nullable', 'string', 'in:pending,granted,refused']]);
        $rows = EditRequest::query()->with(['submission.form', 'submission.period', 'submission.district', 'submission.zone', 'submission.church', 'requester'])
            ->when($input['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->latest()->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (EditRequest $r) => self::present($r))->values()]);
    }

    public function grant(Request $request, EditRequest $editRequest): JsonResponse
    {
        $input = $request->validate(['hours' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('cuc.edit_grant_hours.max', 168)]]);
        $hours = (int) ($input['hours'] ?? config('cuc.edit_grant_hours.default', 24));

        return response()->json(['edit_request' => self::present(SubmissionEditService::grant($editRequest, $request->user(), $hours))]);
    }

    public function refuse(Request $request, EditRequest $editRequest): JsonResponse
    {
        $input = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['edit_request' => self::present(SubmissionEditService::refuse($editRequest, $request->user(), $input['note'] ?? null))]);
    }

    /** @return array<string, mixed> */
    private static function present(EditRequest $r): array
    {
        $s = $r->submission;

        return [
            'id' => $r->id,
            'status' => $r->status,
            'form' => $s?->form?->name,
            'period' => $s?->period?->label,
            'subject' => $s ? SubmissionService::subjectName($s) : null,
            'reference_no' => $s?->reference_no,
            'requester' => $r->requester ? ['id' => $r->requester->id, 'name' => $r->requester->name] : null,
            'reason' => $r->reason,
            'requested_at' => $r->created_at?->toIso8601String(),
            'decided_at' => $r->decided_at?->toIso8601String(),
            'grant_ends_at' => $r->grant_ends_at?->toIso8601String(),
        ];
    }
}
