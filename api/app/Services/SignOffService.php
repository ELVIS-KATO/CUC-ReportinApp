<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\Submission;
use App\Models\SubmissionSignoff;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * D3: only the church treasurer (or assistant, D63) and the district pastor (or an associate, D24)
 * confirm a treasury report. The treasurer's send is their confirmation; the pastor confirms or
 * returns it. Both present and not cleared = finalised.
 */
final class SignOffService
{
    public const TREASURER = 'treasurer';

    public const PASTOR = 'pastor';

    /** On send of a treasury form by a treasurer of the church: the treasurer side. */
    public static function recordSend(Submission $submission, User $user): void
    {
        if (! $submission->form->requires_sign_off || ! $user->currentChurchIds()->contains((int) $submission->church_id)) {
            return;
        }
        self::sign($submission, $user, self::TREASURER);
    }

    public static function pastorSignOff(Submission $submission, User $user): Submission
    {
        if (! $submission->form->requires_sign_off) {
            throw AppException::invalid('not_a_treasury_form', 'submission');
        }
        if ($submission->status !== 'submitted') {
            throw AppException::invalid('not_submitted', 'submission');
        }
        if (! $user->hasPermissionTo('reports.sign_off') || ! $user->currentDistrictIds()->contains((int) $submission->district_id)) {
            throw AppException::forbidden();
        }

        return DB::transaction(function () use ($submission, $user) {
            self::sign($submission, $user, self::PASTOR);
            AuditLogger::record('submission.sign_off', $submission->conference_id, $user->id, 'submission', $submission->id, [
                'reference_no' => $submission->reference_no, 'side' => self::PASTOR,
            ]);

            return $submission->refresh();
        });
    }

    /** N4 (recommended, unconfirmed): an edit or a return clears the pastor's confirmation; it is asked again. */
    public static function clear(Submission $submission, string $reason, array $sides = [self::TREASURER, self::PASTOR]): void
    {
        $cleared = SubmissionSignoff::query()->where('submission_id', $submission->id)->whereIn('side', $sides)
            ->whereNull('cleared_at')->update(['cleared_at' => now(), 'cleared_reason' => $reason]);
        if ($cleared > 0 && $submission->finalised_at !== null) {
            $submission->forceFill(['finalised_at' => null])->save();
        }
    }

    /** @return array{treasurer: ?array, pastor: ?array, finalised_at: ?string} */
    public static function summary(Submission $submission): array
    {
        $live = SubmissionSignoff::query()->with('user:id,name')->where('submission_id', $submission->id)
            ->whereNull('cleared_at')->get()->keyBy('side');
        $side = fn (string $s) => $live->has($s) ? ['by' => $live[$s]->user?->name, 'at' => $live[$s]->signed_at->toIso8601String()] : null;

        return ['treasurer' => $side(self::TREASURER), 'pastor' => $side(self::PASTOR), 'finalised_at' => $submission->finalised_at?->toIso8601String()];
    }

    private static function sign(Submission $submission, User $user, string $side): void
    {
        self::clear($submission, 'replaced', [$side]);
        SubmissionSignoff::query()->create([
            'conference_id' => $submission->conference_id, 'submission_id' => $submission->id,
            'side' => $side, 'user_id' => $user->id, 'signed_at' => now(),
        ]);
        $sides = SubmissionSignoff::query()->where('submission_id', $submission->id)->whereNull('cleared_at')->pluck('side')->unique();
        if ($sides->contains(self::TREASURER) && $sides->contains(self::PASTOR)) {
            $submission->forceFill(['finalised_at' => now()])->save();
        }
    }
}
