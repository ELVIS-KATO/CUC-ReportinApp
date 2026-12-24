<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\Submission;
use App\Support\ConferenceClock;

/**
 * D33: when a report may be sent is a reporting-policy choice per cycle (or per form): any time,
 * after the period ends, after the period's monthly reports are in (submitted or waived), or both.
 */
final class SendGate
{
    /** @return array{open: bool, gate: string, opens_on?: string, missing?: array} */
    public static function state(Submission $submission): array
    {
        $gate = (string) ReportingRules::value($submission->form, $submission->period, 'send_gate');
        $state = ['open' => true, 'gate' => $gate];

        if (in_array($gate, ['after_period_end', 'after_period_end_and_monthlies'], true)) {
            $ends = ConferenceClock::parse($submission->period->ends_on->toDateString(), $submission->conference_id)->endOfDay();
            if ($ends->isFuture()) {
                $state['open'] = false;
                $state['opens_on'] = $ends->copy()->addDay()->toDateString();
            }
        }
        if (in_array($gate, ['after_monthlies', 'after_period_end_and_monthlies'], true)) {
            $missing = SubmissionService::missingMonthlyMonths($submission);
            if ($missing !== []) {
                $state['open'] = false;
                $state['missing'] = $missing;
            }
        }

        return $state;
    }

    public static function assertOpen(Submission $submission): void
    {
        $state = self::state($submission);
        if ($state['open']) {
            return;
        }
        if (isset($state['missing']) && ! isset($state['opens_on'])) {
            // The monthlies gate alone keeps the error the app already shows.
            $names = implode(', ', array_column($state['missing'], 'label'));
            throw AppException::invalid('missing_monthly_reports', 'answers', ['months' => $names],
                "The monthly church report is still missing for {$names} — submit it (or ask the office for a waiver) before this quarterly report can go in.");
        }
        $reason = isset($state['opens_on']) ? 'it can be sent from '.$state['opens_on'].'.' : 'the monthly reports are still missing.';
        throw new AppException(422, 'send_gate_closed', ['reason' => $reason], details: $state);
    }
}
