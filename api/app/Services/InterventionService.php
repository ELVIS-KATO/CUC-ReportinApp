<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\Intervention;
use App\Models\Submission;
use App\Models\User;
use App\Services\Translations\FormLabels;
use App\Support\Access;
use Illuminate\Support\Facades\DB;

/**
 * D62, D69: the IT admin (or a system owner) may look at one report only after a recipient of its
 * form approves, read-only and for a limited time. Every look is audited; member names in giving
 * sections are masked. An intervention never marks a report received (D75).
 */
final class InterventionService
{
    public static function request(User $user, Submission $submission, string $reason): Intervention
    {
        if (! $user->hasPermissionTo('interventions.request')) {
            throw AppException::forbidden();
        }
        $open = Intervention::query()->where('submission_id', $submission->id)->where('requested_by', $user->id)
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhere(fn ($q) => $q->where('status', 'approved')->where('expires_at', '>', now())))
            ->exists();
        if ($open) {
            throw AppException::conflict('intervention_pending');
        }
        $intervention = Intervention::query()->create([
            'conference_id' => $submission->conference_id, 'submission_id' => $submission->id,
            'requested_by' => $user->id,
            'requester_kind' => $user->hasRole(Access::SYSTEM_OWNER) ? 'system_owner' : 'it_admin',
            'reason' => $reason, 'status' => 'pending',
        ]);
        AuditLogger::record('intervention.request', $submission->conference_id, $user->id, 'intervention', $intervention->id, [
            'submission_id' => $submission->id, 'reference_no' => $submission->reference_no,
        ]);
        NotificationService::notify(RecipientResolver::recipientUsers($submission->form), $submission->conference_id, 'intervention_requested',
            ['name' => $user->name, 'reference' => (string) $submission->reference_no, 'form' => $submission->form->name],
            ['intervention_id' => $intervention->id, 'submission_id' => $submission->id]);

        return $intervention;
    }

    public static function canDecide(User $user, Intervention $intervention): bool
    {
        return $user->hasPermissionTo('interventions.decide')
            && RecipientResolver::isRecipient($user, $intervention->submission->form)
            && $user->id !== $intervention->requested_by;
    }

    public static function approve(Intervention $intervention, User $user, int $hours): Intervention
    {
        return self::decide($intervention, $user, 'approved', null, $hours);
    }

    public static function refuse(Intervention $intervention, User $user, ?string $note): Intervention
    {
        return self::decide($intervention, $user, 'refused', $note, null);
    }

    public static function revoke(Intervention $intervention, User $user): Intervention
    {
        if (! self::canDecide($user, $intervention)) {
            throw AppException::forbidden();
        }
        if (! $intervention->isLive()) {
            throw AppException::invalid('intervention_not_live', 'intervention');
        }
        $intervention->update(['status' => 'revoked', 'expires_at' => now()]);
        AuditLogger::record('intervention.revoke', $intervention->conference_id, $user->id, 'intervention', $intervention->id, [
            'submission_id' => $intervention->submission_id,
        ]);

        return $intervention->refresh();
    }

    private static function decide(Intervention $intervention, User $user, string $status, ?string $note, ?int $hours): Intervention
    {
        if (! self::canDecide($user, $intervention)) {
            throw AppException::forbidden();
        }
        if ($intervention->status !== 'pending') {
            throw AppException::conflict('not_pending');
        }

        return DB::transaction(function () use ($intervention, $user, $status, $note, $hours) {
            $intervention->update([
                'status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note,
                'grant_hours' => $hours, 'expires_at' => $hours ? now()->addHours($hours) : null,
            ]);
            AuditLogger::record('intervention.'.($status === 'approved' ? 'approve' : 'refuse'), $intervention->conference_id, $user->id, 'intervention', $intervention->id, [
                'submission_id' => $intervention->submission_id, 'hours' => $hours,
            ]);
            NotificationService::notify([$intervention->requested_by], $intervention->conference_id, 'intervention_decided',
                ['decision' => $status, 'reference' => (string) $intervention->submission->reference_no, 'note' => (string) $note],
                ['intervention_id' => $intervention->id]);

            return $intervention->refresh();
        });
    }

    /**
     * The read-only report for the requester while the intervention is live. Giving sections keep
     * their figures (the recipient approved the look) but member names are masked (D69).
     *
     * @return array<string, mixed>
     */
    public static function view(Intervention $intervention, User $user): array
    {
        if ($intervention->requested_by !== $user->id) {
            throw AppException::forbidden();
        }
        if (! $intervention->isLive()) {
            throw AppException::invalid('intervention_not_live', 'intervention');
        }
        $submission = Submission::withoutGlobalScope('conference')->with(['form', 'period', 'district', 'zone', 'church', 'formVersion'])
            ->findOrFail($intervention->submission_id);
        $definition = $submission->formVersion->definition;
        $answers = GivingAccess::maskNames($definition, $submission->answers ?? []);
        AuditLogger::record('intervention.view', $intervention->conference_id, $user->id, 'submission', $submission->id, [
            'intervention_id' => $intervention->id, 'reference_no' => $submission->reference_no,
        ]);

        return [
            'id' => $submission->id,
            'reference_no' => $submission->reference_no,
            'status' => $submission->status,
            'form' => ['id' => $submission->form->id, 'key' => $submission->form->key, 'name' => $submission->form->name],
            'period' => ['id' => $submission->period->id, 'label' => $submission->period->label],
            'subject' => SubmissionService::subjectName($submission),
            'definition' => FormLabels::overlay($definition, $submission->form->key, (int) $submission->conference_id),
            'answers' => $answers,
            'submitted_at' => $submission->submitted_at?->toIso8601String(),
            'read_only' => true,
            'expires_at' => $intervention->expires_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function present(Intervention $i): array
    {
        $s = $i->submission;

        return [
            'id' => $i->id, 'status' => $i->isLive() || $i->status !== 'approved' ? $i->status : 'expired',
            'submission' => $s ? ['id' => $s->id, 'reference_no' => $s->reference_no, 'form' => $s->form?->name, 'period' => $s->period?->label] : null,
            'requester' => $i->requester ? ['id' => $i->requester->id, 'name' => $i->requester->name] : null,
            'requester_kind' => $i->requester_kind, 'reason' => $i->reason,
            'decided_at' => $i->decided_at?->toIso8601String(), 'expires_at' => $i->expires_at?->toIso8601String(),
            'requested_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
