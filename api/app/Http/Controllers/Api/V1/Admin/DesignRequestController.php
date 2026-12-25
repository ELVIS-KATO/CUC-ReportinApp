<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\FormRequest;
use App\Services\Forms\FormPresenter;
use App\Services\Forms\FormRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The IT admin's inbox of form requests (B5; D4, D19): every request of the conference, accepted
 * (`open` → `building`) or declined with a note. The requesting unit hears a decline.
 */
class DesignRequestController extends Controller
{
    private const STATUSES = [
        FormRequest::OPEN, FormRequest::BUILDING, FormRequest::IN_REVIEW, FormRequest::APPROVED,
        FormRequest::PUBLISHED, FormRequest::DECLINED, FormRequest::WITHDRAWN,
    ];

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'kind' => ['nullable', Rule::in(FormRequest::KINDS)],
        ]);

        return response()->json(['data' => FormRequest::query()->with(['unit', 'form', 'requester', 'decider'])
            ->when($input['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($input['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (FormRequest $r) => FormPresenter::request($r))->values()]);
    }

    public function accept(Request $request, int $id): JsonResponse
    {
        $row = $this->find($id);
        if ($row->status !== FormRequest::OPEN) {
            throw AppException::conflict('request_closed');
        }
        FormRequests::move($row, FormRequest::BUILDING, $request->user(), 'form_request.accept', [
            'decided_by' => $request->user()->id, 'decided_at' => now(),
        ]);

        return response()->json(['request' => FormPresenter::request($row->fresh(['unit', 'form', 'requester', 'decider']))]);
    }

    public function decline(Request $request, int $id): JsonResponse
    {
        $input = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $row = $this->find($id);
        if (! in_array($row->status, FormRequests::DECLINABLE, true)) {
            throw AppException::conflict('request_closed');
        }
        FormRequests::move($row, FormRequest::DECLINED, $request->user(), 'form_request.decline', [
            'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $input['note'],
        ], ['note' => $input['note']]);
        FormRequests::notifyDecided($row, 'declined');

        return response()->json(['request' => FormPresenter::request($row->fresh(['unit', 'form', 'requester', 'decider']))]);
    }

    private function find(int $id): FormRequest
    {
        return FormRequest::query()->whereKey($id)->first() ?? throw AppException::notFound();
    }
}
