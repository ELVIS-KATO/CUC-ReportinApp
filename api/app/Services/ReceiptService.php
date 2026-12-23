<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\Submission;
use App\Models\SubmissionReceipt;
use App\Models\SubmissionRevision;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Per-unit receipt of a sent report (D64, D74, D75). Each receiving unit marks it received for
 * itself, or it is marked automatically the first time a member of that unit opens it. The
 * submission's own received_at ("Date received" on the paper) is set once the owner unit, or the
 * only receiving unit, has received it, so single-recipient forms behave exactly as before.
 */
final class ReceiptService
{
    public static function mark(Submission $submission, User $actor, string $source = 'manual'): Submission
    {
        if ($submission->status !== 'submitted') {
            throw AppException::invalid('not_submitted', 'submission');
        }
        $units = RecipientResolver::receivingUnitsOf($actor, $submission->form);
        if ($units->isEmpty()) {
            throw AppException::forbidden('not_a_recipient');
        }

        return DB::transaction(function () use ($submission, $actor, $source, $units) {
            // Row lock first: two opens at once (two devices, a prefetch) must not both insert the
            // same unit's receipt or the same revision number.
            $submission = Submission::withoutGlobalScope('conference')->lockForUpdate()->findOrFail($submission->id);
            if ($submission->status !== 'submitted') {
                // Returned or reopened between the open and the lock: an automatic receipt simply
                // does not happen (the GET still shows the report); a manual one is refused.
                if ($source === 'auto') {
                    return $submission;
                }
                throw AppException::invalid('not_submitted', 'submission');
            }
            $new = self::record($submission, $units->all(), $source === 'manual' ? $actor->id : null, $source);
            if ($new === []) {
                return $submission;
            }
            AuditLogger::record($source === 'auto' ? 'submission.received_auto' : 'submission.received',
                $submission->conference_id, $actor->id, 'submission', $submission->id,
                ['reference_no' => $submission->reference_no, 'units' => $new, 'source' => $source]);

            return $submission->refresh();
        });
    }

    /** D75: opening a sent report counts as receipt for the opener's receiving units, once. */
    public static function autoOnOpen(Submission $submission, User $viewer): void
    {
        if (! config('cuc.auto_receipt_on_open') || $submission->status !== 'submitted') {
            return;
        }
        $units = RecipientResolver::receivingUnitsOf($viewer, $submission->form);
        if ($units->isEmpty()) {
            return;
        }
        $have = SubmissionReceipt::query()->where('submission_id', $submission->id)->pluck('department_id')->map(fn ($id) => (int) $id);
        if ($units->diff($have)->isEmpty()) {
            return;
        }
        self::mark($submission, $viewer, 'auto');
    }

    /** @return list<array{unit: ?string, source: string, at: string}> */
    public static function summary(Submission $submission): array
    {
        return SubmissionReceipt::query()->with('unit:id,name')->where('submission_id', $submission->id)->orderBy('received_at')->get()
            ->map(fn (SubmissionReceipt $r) => ['unit' => $r->unit?->name, 'unit_id' => $r->department_id, 'source' => $r->source, 'at' => $r->received_at->toIso8601String()])
            ->values()->all();
    }

    /** @param list<int> $unitIds @return list<int> units newly marked */
    private static function record(Submission $submission, array $unitIds, ?int $by, string $source): array
    {
        $have = SubmissionReceipt::query()->where('submission_id', $submission->id)->pluck('department_id')->map(fn ($id) => (int) $id)->all();
        $new = array_values(array_diff($unitIds, $have));
        foreach ($new as $unitId) {
            SubmissionReceipt::query()->create([
                'conference_id' => $submission->conference_id, 'submission_id' => $submission->id,
                'department_id' => $unitId, 'received_by' => $by, 'received_at' => now(), 'source' => $source,
            ]);
        }

        $recipients = RecipientResolver::recipientUnitIds($submission->form);
        $officeUnit = $submission->form->department_id !== null && $recipients->contains((int) $submission->form->department_id)
            ? (int) $submission->form->department_id
            : ($recipients->count() === 1 ? (int) $recipients->first() : null);
        if ($new !== [] && $submission->received_at === null && $officeUnit !== null && in_array($officeUnit, [...$have, ...$new], true)) {
            $submission->received_at = now();
            $submission->received_by = $by;
            $submission->save();
            SubmissionRevision::create([
                'conference_id' => $submission->conference_id,
                'submission_id' => $submission->id,
                'version' => ($submission->revisions()->max('version') ?? 0) + 1,
                'snapshot' => ['status' => 'submitted', 'source' => $source],
                'action' => 'received',
                'actor_id' => $by,
            ]);
        }

        return $new;
    }
}
