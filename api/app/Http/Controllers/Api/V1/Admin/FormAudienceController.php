<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\FormAudience;
use App\Models\FormRequest;
use App\Models\FormVersion;
use App\Services\AuditLogger;
use App\Services\Forms\FormAudiences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * D27, D74: who a form is sent to and who may see it, optionally per section (form_audiences.manage,
 * the IT admin). Phase 5 (B8, L147): a change needs a request of the owner unit (`request_id`), or
 * is staged on the unpublished version (`stage`) and applied when the owner approves it. The owner
 * and the recipients are always viewers; ticks never open giving by name (D2).
 */
class FormAudienceController extends Controller
{
    public function show(Form $form): JsonResponse
    {
        return response()->json(self::payloadFor($form));
    }

    public function update(Request $request, Form $form): JsonResponse
    {
        $rowRules = fn (string $p) => [
            $p => ['present', 'array', 'max:100'],
            "$p.*.unit_key" => ['nullable', 'string', 'max:60'],
            "$p.*.audience" => ['nullable', Rule::in([FormAudience::AUDIENCE_UNIT, FormAudience::AUDIENCE_ZONE_LEADERS])],
            "$p.*.section_key" => ['nullable', 'string', 'max:60'],
        ];
        $input = $request->validate([
            ...$rowRules('recipients'), ...$rowRules('viewers'),
            'request_id' => ['nullable', 'integer'],
            'stage' => ['nullable', 'boolean'],
        ]);
        $requestId = isset($input['request_id']) ? (int) $input['request_id'] : null;
        $stage = (bool) ($input['stage'] ?? false);
        // L147: exactly one of an owner request or staging for the owner's approval.
        if (($requestId !== null) === $stage) {
            throw AppException::invalid('owner_request_required', 'request_id');
        }
        $draft = $form->draftVersion();
        $user = $request->user();

        if ($stage) {
            if ($draft === null) {
                throw AppException::invalid('no_draft', 'stage');
            }
            // The owner reviews what is staged: nothing changes once the version is in review.
            if ($draft->state === FormVersion::STATE_IN_REVIEW) {
                throw AppException::conflict('draft_in_review');
            }
            $staged = FormAudiences::present(FormAudiences::rows($form, $input['recipients'], $input['viewers'], $draft));
            $before = self::payloadFor($form);
            $draft->update(['staged_settings' => ['audiences' => $staged] + ($draft->staged_settings ?? [])]);
            AuditLogger::record('form_audiences.update', $form->conference_id, $user->id, 'form', $form->id, [
                'before' => $before, 'after' => $staged, 'staged' => true, 'version' => $draft->version,
            ]);

            return response()->json(self::payloadFor($form));
        }

        $formRequest = FormAudiences::usableRequest($form, $requestId);
        $rows = FormAudiences::rows($form, $input['recipients'], $input['viewers'], $draft);
        $before = self::payloadFor($form);
        DB::transaction(function () use ($form, $rows, $formRequest) {
            FormAudiences::replace($form, $rows);
            // A ticks request is done once its change is applied; a change request goes on to a version.
            if ($formRequest->kind === 'settings') {
                $formRequest->update(['status' => FormRequest::PUBLISHED]);
            }
        });
        $after = self::payloadFor($form);
        AuditLogger::record('form_audiences.update', $form->conference_id, $user->id, 'form', $form->id, [
            'before' => $before, 'after' => $after, 'request_id' => $formRequest->id,
        ]);

        return response()->json($after);
    }

    /** @return array<string, mixed> the ticks of a form: owner, Sent to, Seen by, and what is staged for approval */
    public static function payloadFor(Form $form): array
    {
        $draft = $form->draftVersion();

        return FormAudiences::live($form) + ['staged' => $draft?->staged_settings['audiences'] ?? null];
    }
}
