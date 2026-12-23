<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Intervention;
use App\Models\Submission;
use App\Services\InterventionService;
use App\Services\RecipientResolver;
use App\Services\SubmissionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * D62, D69: the IT admin (or a system owner) finds a report by its metadata, asks a recipient of the
 * form to let them look, and reads it read-only while the approval lasts. No answers ever leave the
 * index; every look is audited in InterventionService.
 */
class InterventionController extends Controller
{
    /** Metadata only: reference, form, period, subject, status. */
    public function reportIndex(Request $request): JsonResponse
    {
        $input = $request->validate([
            'reference' => ['nullable', 'string', 'max:60'],
            'form' => ['nullable', 'string', 'max:60'],
            'period' => ['nullable', 'integer'],
            'district' => ['nullable', 'integer'],
        ]);
        $rows = Submission::query()->with(['form:id,key,name', 'period:id,label', 'district:id,name', 'zone:id,name', 'church:id,name'])
            ->whereIn('status', ['submitted', 'returned'])
            ->when($input['reference'] ?? null, fn (Builder $q, $ref) => $q->where('reference_no', 'like', '%'.$ref.'%'))
            ->when($input['form'] ?? null, fn (Builder $q, $key) => $q->whereHas('form', fn ($f) => $f->where('key', $key)))
            ->when($input['period'] ?? null, fn (Builder $q, $id) => $q->where('period_id', $id))
            ->when($input['district'] ?? null, fn (Builder $q, $id) => $q->where('district_id', $id))
            ->orderByDesc('submitted_at')->limit(100)->get(['id', 'reference_no', 'form_id', 'period_id', 'district_id', 'zone_id', 'church_id', 'status']);

        return response()->json(['data' => $rows->map(fn (Submission $s) => [
            'id' => $s->id,
            'reference_no' => $s->reference_no,
            'form' => ['key' => $s->form?->key, 'name' => $s->form?->name],
            'period' => $s->period?->label,
            'subject' => SubmissionService::subjectName($s),
            'status' => $s->status,
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'submission_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $submission = Submission::query()->findOrFail($input['submission_id']);
        $intervention = InterventionService::request($request->user(), $submission, $input['reason']);

        return response()->json(['intervention' => InterventionService::present($intervention->load(['submission.form', 'submission.period', 'requester']))], 201);
    }

    /** The caller's own requests, or those waiting for the caller's decision. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Intervention::query()->with(['submission.form.audiences', 'submission.period', 'requester'])->latest()->limit(200);
        if ($request->boolean('pending')) {
            $query->where('status', 'pending');
        }
        $rows = $query->get()->filter(fn (Intervention $i) => $i->requested_by === $user->id
            || ($i->submission && $user->hasPermissionTo('interventions.decide') && RecipientResolver::isRecipient($user, $i->submission->form)));

        return response()->json(['data' => $rows->map(fn (Intervention $i) => InterventionService::present($i))->values()]);
    }

    public function approve(Request $request, Intervention $intervention): JsonResponse
    {
        $input = $request->validate(['hours' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('cuc.intervention_hours.max', 72)]]);
        $hours = (int) ($input['hours'] ?? config('cuc.intervention_hours.default', 24));

        return response()->json(['intervention' => InterventionService::present(InterventionService::approve($intervention, $request->user(), $hours))]);
    }

    public function refuse(Request $request, Intervention $intervention): JsonResponse
    {
        $input = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['intervention' => InterventionService::present(InterventionService::refuse($intervention, $request->user(), $input['note'] ?? null))]);
    }

    public function revoke(Request $request, Intervention $intervention): JsonResponse
    {
        return response()->json(['intervention' => InterventionService::present(InterventionService::revoke($intervention, $request->user()))]);
    }

    public function report(Request $request, Intervention $intervention): JsonResponse
    {
        return response()->json(['submission' => InterventionService::view($intervention, $request->user())]);
    }
}
