<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Export\PaperData;
use App\Services\FillSuggestions;
use App\Services\SectionVisibility;
use App\Support\ConferenceClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The paper view of a report (L109, L110), its verification by the code printed in the footer
 * (L112, D13), and "Fill from other reports" (D72). API_CONTRACT.md "Phase 4".
 */
class PaperController extends Controller
{
    /** GET /submissions/{id}/paper?locale=&revision= — the one paper model the PDF and Excel also draw. */
    public function paper(Request $request, Submission $submission): JsonResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $submission), 403, 'This report is outside your scope.');
        $input = $request->validate([
            'locale' => ['nullable', 'string', Rule::in(ConfigController::languages((int) $request->user()->conference_id)['enabled'])],
            'revision' => ['nullable', 'integer', 'min:1'],
        ]);

        $revision = null;
        if (isset($input['revision'])) {
            $revision = SubmissionRevision::query()->where('submission_id', $submission->id)
                ->whereIn('action', SubmissionRevision::SENT_ACTIONS)
                ->where('version', (int) $input['revision'])
                ->first() ?? throw AppException::notFound();
        }

        $paper = PaperData::build($submission, $request->user(), $input['locale'] ?? 'en', $revision, 'paper');

        return response()->json(['paper' => $paper]);
    }

    /**
     * GET /verify/{token} — the printed version a verify code belongs to, for a viewer allowed to see
     * the report (same scope, section visibility and giving audit). Anyone else, and any unknown or
     * malformed code, gets the same plain "not available", so a code never reveals a report.
     */
    public function verify(Request $request, string $token): JsonResponse
    {
        $user = $request->user();
        if (preg_match('/^[A-Za-z0-9]{'.SubmissionRevision::TOKEN_LENGTH.'}$/', $token) !== 1) {
            throw AppException::notFound('not_available');
        }
        $revision = SubmissionRevision::query()->where('verify_token', $token)
            ->whereIn('action', SubmissionRevision::SENT_ACTIONS)->first();
        $submission = $revision ? Submission::query()->find($revision->submission_id) : null;
        if ($submission === null || ! Gate::forUser($user)->allows('view', $submission)
            || ! self::seesAnySection($submission, $user)) {
            throw AppException::notFound('not_available');
        }

        $locale = $request->validate([
            'locale' => ['nullable', 'string', Rule::in(ConfigController::languages((int) $user->conference_id)['enabled'])],
        ])['locale'] ?? 'en';
        $paper = PaperData::build($submission, $user, $locale, $revision, 'verify');
        $latest = $paper['submission']['latest_revision'];

        // The code itself is a capability: it is never written to the audit log.
        AuditLogger::record('submission.verify', $submission->conference_id, $user->id, 'submission', $submission->id, [
            'reference_no' => $submission->reference_no, 'revision' => $revision->version,
        ]);

        return response()->json([
            'verify' => [
                'submission_id' => $submission->id,
                'reference_no' => $submission->reference_no,
                'form' => ['key' => $submission->form->key, 'name' => $submission->form->name],
                'period' => $submission->period?->label,
                'subject' => PaperData::subject($submission),
                'revision' => $revision->version,
                'latest_revision' => $latest,
                'is_latest' => $latest === $revision->version,
                'sent_at' => $revision->created_at
                    ? CarbonImmutable::instance($revision->created_at)->setTimezone(ConferenceClock::timezone((int) $submission->conference_id))->toIso8601String()
                    : null,
            ],
            'paper' => $paper,
        ]);
    }

    /** GET /submissions/{id}/suggestions — D72: figures other sent reports hold, for blank cells only. */
    public function suggestions(Request $request, Submission $submission): JsonResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('fill', $submission), 403, 'This report belongs to another district.');

        return response()->json(['cells' => FillSuggestions::for($submission, $request->user())]);
    }

    /** A viewer routed to no part of the report (sign-off aside) has nothing to verify. */
    private static function seesAnySection(Submission $submission, User $user): bool
    {
        [$definition] = SectionVisibility::filter($submission->formVersion->definition, [], $user, $submission);

        return collect($definition['sections'] ?? [])->contains(fn ($s) => ($s['layout'] ?? null) !== 'sign_off');
    }
}
