<?php

namespace App\Services\Treasury;

use App\Exceptions\AppException;
use App\Models\AuditedPeriod;
use App\Models\AuditFinding;
use App\Models\Church;
use App\Models\Period;
use App\Models\Submission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\GivingAccess;
use App\Services\NotificationService;
use App\Services\PermissionHolders;
use App\Services\ReportScope;
use App\Services\SubmissionEditService;
use App\Support\Access;
use App\Support\ConferenceClock;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Church auditors' work (L310.4, L310.5): findings on a treasury report, answered by the treasurer
 * and confirmed by the district pastor, an accepted correction applied as an audit adjustment; and
 * the "Audited" mark on a church's month or quarter, which the Executive Treasurer approves (final,
 * B6) or returns with a reason (L342.1).
 */
final class AuditWork
{
    public static function raise(User $actor, Submission $submission, array $data): AuditFinding
    {
        $church = $submission->church_id ? Church::query()->find($submission->church_id) : null;
        if ($church === null || ! SignOffRequirements::isTreasury($submission) || $submission->status !== 'submitted') {
            throw AppException::invalid('not_a_treasury_form', 'submission');
        }
        if (! $actor->hasPermissionTo('audit.findings.raise')
            || (! TreasuryAccess::isAuditorOf($actor, (int) $church->id) && ! $actor->hasRole(Access::EXECUTIVE_TREASURER))) {
            throw AppException::forbidden();
        }
        // L310.4: paths of the report's own version, a repeating row by its 0-based index (or its id).
        $definition = (array) ($submission->formVersion?->definition ?? []);
        $answers = (array) ($submission->answers ?? []);
        $path = isset($data['path']) && $data['path'] !== '' ? (string) $data['path'] : null;
        if ($path !== null && ! FindingPaths::exists($definition, $answers, $path)) {
            throw AppException::invalid('validation_failed', 'path');
        }
        // L336.8: stored by the row's id, read from the report as the auditor sees it now, so a later
        // edit that adds or removes a row never moves the finding onto another giver's row.
        $path = $path === null ? null : FindingPaths::byId($definition, $answers, (string) FindingPaths::place($answers, $path));
        $correction = null;
        if (is_array($data['correction'] ?? null)) {
            $target = FindingPaths::place($answers, (string) $data['correction']['path']) ?? (string) $data['correction']['path'];
            $locked = RollupFill::paths($submission, $definition, $answers);
            if (collect($locked)->contains(fn (string $l) => RollupFill::overlaps($target, $l))) {
                throw new AppException(422, 'rollup_locked', details: ['field' => 'correction.path', 'paths' => [$target]]);
            }
            $element = FindingPaths::inputCell($definition, $answers, $target);
            if ($element === null) {
                throw AppException::invalid('validation_failed', 'correction.path');
            }
            $value = $data['correction']['value'] ?? null;
            $valid = FindingPaths::validValue($element, $value, (int) $church->id);
            if ($valid !== true) {
                throw AppException::invalid($valid === 'giver_not_in_church' ? 'giver_not_in_church' : 'validation_failed', 'correction.value');
            }
            // L337.7: the auditor's screen says what it saw; a report edited since never takes the correction.
            if (array_key_exists('old', $data['correction']) && ! self::sameValue(data_get($answers, $target), $data['correction']['old'])) {
                throw AppException::conflict('correction_stale');
            }
            $correction = ['path' => FindingPaths::byId($definition, $answers, $target), 'old' => data_get($answers, $target), 'new' => $value];
        }

        return DB::transaction(function () use ($actor, $submission, $church, $data, $correction, $path) {
            // B15 (L313.3): nothing changes after the mark, so a correction there is refused now; the
            // church row is locked so the mark cannot be checked while this finding is being written.
            self::lockChurch((int) $church->id);
            if ($correction !== null) {
                SubmissionEditService::assertNotAudited($submission);
            }
            $finding = AuditFinding::query()->create([
                'conference_id' => $submission->conference_id, 'submission_id' => $submission->id, 'church_id' => $church->id,
                'path' => $path ?? ($correction['path'] ?? null),
                'note' => mb_substr(trim((string) $data['note']), 0, 5000), 'correction' => $correction,
                'status' => AuditFinding::OPEN, 'raised_by' => $actor->id,
            ]);
            AuditLogger::record('finding.raise', $submission->conference_id, $actor->id, 'submission', $submission->id, [
                'finding_id' => $finding->id, 'church_id' => $church->id, 'correction' => $correction !== null,
            ]);
            NotificationService::notify(self::treasurersOf($church), $submission->conference_id, 'finding_raised',
                ['church' => $church->name, 'reference' => (string) $submission->reference_no, 'name' => $actor->name], ['submission_id' => $submission->id, 'finding_id' => $finding->id]);

            return $finding;
        });
    }

    public static function answer(User $actor, AuditFinding $finding, string $response, string $note): AuditFinding
    {
        if (! $actor->hasPermissionTo('audit.findings.answer') || ! TreasuryAccess::isTreasurerOf($actor, (int) $finding->church_id)) {
            throw AppException::notFound();
        }

        return DB::transaction(function () use ($actor, $finding, $response, $note) {
            $locked = AuditFinding::query()->with(['church', 'submission'])->lockForUpdate()->findOrFail($finding->id);
            if ($locked->status !== AuditFinding::OPEN) {
                throw AppException::conflict('finding_answered');
            }
            $locked->forceFill([
                'status' => $response === 'accept' ? AuditFinding::ACCEPTED : AuditFinding::DISPUTED,
                'answered_by' => $actor->id, 'answered_at' => now(), 'answer_response' => $response, 'answer_note' => mb_substr(trim($note), 0, 5000),
            ])->save();
            AuditLogger::record('finding.answer', $locked->conference_id, $actor->id, 'submission', $locked->submission_id, ['finding_id' => $locked->id, 'response' => $response]);
            NotificationService::notify(GiverMerges::pastors($locked->church), $locked->conference_id, 'finding_answered', [
                'church' => $locked->church->name, 'response' => __('cuc.treasury.response_'.$response),
                'reference' => (string) $locked->submission?->reference_no, 'name' => $actor->name,
            ], ['submission_id' => $locked->submission_id, 'finding_id' => $locked->id]);

            return $locked;
        });
    }

    public static function confirm(User $actor, AuditFinding $finding, ?string $note): AuditFinding
    {
        $church = Church::query()->findOrFail($finding->church_id);
        if (! $actor->hasPermissionTo('audit.findings.confirm') || ! TreasuryAccess::isPastorOf($actor, $church)) {
            throw AppException::notFound();
        }

        $closed = DB::transaction(function () use ($actor, $finding, $note) {
            self::lockChurch((int) $finding->church_id);
            $locked = AuditFinding::query()->lockForUpdate()->findOrFail($finding->id);
            if (! in_array($locked->status, [AuditFinding::ACCEPTED, AuditFinding::DISPUTED], true)) {
                throw AppException::conflict('finding_not_answered');
            }
            $applied = false;
            $version = null;
            $reason = null;
            $correction = is_array($locked->correction) ? $locked->correction : null;
            if ($locked->status === AuditFinding::ACCEPTED && $correction !== null) {
                // L336.9: locked here, so the row looked up below is the row the adjustment writes.
                $submission = Submission::query()->lockForUpdate()->findOrFail($locked->submission_id);
                // L313.3: an audited period is closed, even for a finding accepted before the mark.
                SubmissionEditService::assertNotAudited($submission);
                // L336.8: through the row's id. L336.9: a row no longer in the report takes no
                // correction; the finding closes not applied, and nothing is written to the report.
                $at = FindingPaths::place($submission->answers ?? [], (string) $correction['path']);
                if ($at === null) {
                    $reason = AuditFinding::REASON_ROW_REMOVED;
                } else {
                    // L315.5.9: compared exactly once numbers are normalised, so a typed 0 is never a blank.
                    if (! self::sameValue(data_get($submission->answers ?? [], $at), $correction['old'])) {
                        throw AppException::conflict('correction_stale');
                    }
                    $version = SubmissionEditService::auditAdjustment($submission, $actor, (int) $locked->id, (string) $correction['path'], $correction['new']);
                    $applied = true;
                }
            }
            $locked->forceFill([
                'status' => AuditFinding::CLOSED, 'outcome' => $applied ? 'applied' : 'not_applied', 'outcome_reason' => $reason,
                'confirmed_by' => $actor->id, 'confirmed_at' => now(), 'confirm_note' => $note === null ? null : mb_substr(trim($note), 0, 5000),
                'revision_version' => $version,
            ])->save();
            AuditLogger::record('finding.confirm', $locked->conference_id, $actor->id, 'submission', $locked->submission_id, ['finding_id' => $locked->id, 'applied' => $applied] + ($reason === null ? [] : ['reason' => $reason]));

            return $locked;
        });
        $church = Church::query()->findOrFail($closed->church_id);
        NotificationService::notify(collect([$closed->raised_by])->merge(self::treasurersOf($church)->pluck('id'))->unique()->all(), $closed->conference_id, 'finding_closed', [
            'church' => $church->name, 'outcome' => self::outcomeWords($closed),
            'reference' => (string) Submission::withoutGlobalScope('conference')->whereKey($closed->submission_id)->value('reference_no'), 'name' => $actor->name,
        ], ['submission_id' => $closed->submission_id, 'finding_id' => $closed->id]);

        return $closed;
    }

    /** The findings a person may read: those on reports they may view (each report decided once, L315.5.7). */
    public static function visibleTo(User $user, array $filters): Collection
    {
        $seen = [];

        return AuditFinding::query()->with(['church', 'raiser:id,name', 'answerer:id,name', 'confirmer:id,name', 'submission.formVersion', 'submission.form'])
            ->when(isset($filters['submission_id']), fn ($q) => $q->where('submission_id', (int) $filters['submission_id']))
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['church']), fn ($q) => $q->where('church_id', (int) $filters['church']))
            ->when(isset($filters['district']), fn ($q) => $q->whereIn('church_id', Church::query()->where('district_id', (int) $filters['district'])->select('id')))
            ->latest('id')->limit(500)->get()
            ->filter(fn (AuditFinding $f) => $f->submission !== null && ($seen[$f->submission_id] ??= ReportScope::canView($user, $f->submission)))->values();
    }

    /**
     * L315.3 (D2): the findings as the reader sees them. A correction of a giving cell shown
     * unmasked is a read of members' giving: one `giving.view` (context `findings`) per report, at
     * most once an hour per reader and report, and the answer is no-store.
     *
     * @param  iterable<AuditFinding>  $findings
     * @return list<array<string, mixed>>
     */
    public static function presentAll(iterable $findings, User $viewer): array
    {
        $rows = [];
        $shown = [];
        $reads = [];
        foreach ($findings as $f) {
            $unmasked = false;
            $rows[] = self::present($f, $viewer, $unmasked, $reads);
            if ($unmasked && $f->submission !== null) {
                $shown[$f->submission_id] = [$f->submission, ($shown[$f->submission_id][1] ?? 0) + 1];
            }
        }
        foreach ($shown as [$submission, $count]) {
            GivingAccess::recordOnce($viewer, $submission, 'findings', $count);
        }

        return $rows;
    }

    /**
     * @param  array<int, bool>  $reads  memo of readsGiving by church id
     * @return array<string, mixed>
     */
    public static function present(AuditFinding $f, User $viewer, bool &$unmasked = false, array &$reads = []): array
    {
        $person = fn (?User $u) => $u ? ['id' => $u->id, 'name' => $u->name] : null;
        $correction = is_array($f->correction) ? $f->correction : null;
        // L336.8: paths are stored by row id and shown as the rows stand now; a row gone is flagged.
        $answers = (array) ($f->submission?->answers ?? []);
        $removed = false;
        $shown = function (?string $path) use ($answers, &$removed): ?string {
            if ($path === null || $path === '') {
                return $path;
            }
            $place = FindingPaths::place($answers, $path);
            $removed = $removed || $place === null;

            return $place ?? $path;
        };
        $path = $shown($f->path);
        if ($correction !== null) {
            $correction['path'] = $shown((string) ($correction['path'] ?? ''));
        }
        $unmasked = false;
        if ($correction !== null && $f->church !== null && self::isGivingPath($f, (string) $correction['path'])) {
            if ($reads[$f->church->id] ??= TreasuryAccess::readsGiving($viewer, $f->church)) {
                $unmasked = true;
            } else {
                $correction = ['path' => $correction['path'], 'old' => GivingAccess::MASK, 'new' => GivingAccess::MASK];
            }
        }

        return [
            'id' => $f->id, 'submission_id' => $f->submission_id,
            'church' => $f->church ? ['id' => $f->church->id, 'name' => $f->church->name] : null,
            'path' => $path, 'row_removed' => $removed, 'note' => $f->note, 'correction' => $correction,
            'status' => $f->status, 'outcome' => $f->outcome, 'outcome_reason' => $f->outcome_reason,
            'raised_by' => $person($f->raiser), 'raised_at' => $f->created_at?->toIso8601String(),
            'answer' => $f->answered_at === null ? null : [
                'by' => $person($f->answerer), 'at' => $f->answered_at->toIso8601String(),
                'response' => $f->answer_response,
                'note' => $f->answer_note,
            ],
            'confirmed' => $f->confirmed_at === null ? null : ['by' => $person($f->confirmer), 'at' => $f->confirmed_at->toIso8601String(), 'note' => $f->confirm_note],
            'revision' => $f->revision_version,
        ];
    }

    /** L310.5: an assigned auditor marks a church's month or quarter that has ended "Audited". */
    public static function markPeriod(User $actor, Church $church, Period $period, ?string $note): AuditedPeriod
    {
        if (! TreasuryAccess::isAuditorOf($actor, (int) $church->id)) {
            throw AppException::forbidden();
        }
        if (! in_array($period->cycle, ['monthly', 'quarterly'], true) || $period->ends_on->toDateString() >= ConferenceClock::today((int) $church->conference_id)) {
            throw AppException::invalid('validation_failed', 'period_id');
        }

        return DB::transaction(function () use ($actor, $church, $period, $note) {
            self::lockChurch((int) $church->id);
            $existing = AuditedPeriod::query()->with('auditor:id,name')->where('church_id', $church->id)->where('period_id', $period->id)->lockForUpdate()->first();
            if ($existing !== null) {
                throw new AppException(409, 'period_audited', ['name' => (string) $existing->auditor?->name, 'date' => (string) $existing->audited_at?->format('j M Y')],
                    details: ['by' => $existing->auditor?->name, 'at' => $existing->audited_at?->toIso8601String()]);
            }
            // L313.3: the findings of the period are settled first, so nothing changes after the mark.
            $open = self::unsettledIn($church, $period->starts_on->toDateString(), $period->ends_on->toDateString());
            if ($open !== []) {
                throw new AppException(409, 'findings_open', ['count' => count($open)], details: ['count' => count($open), 'finding_ids' => $open]);
            }
            // L315.4: an auditor marks a complete period: no week of it sent and not yet final.
            $waiting = self::weeksOpenIn($church, $period->starts_on->toDateString(), $period->ends_on->toDateString());
            if ($waiting !== []) {
                throw new AppException(409, 'weeks_open', ['count' => count($waiting)], details: ['count' => count($waiting), 'submission_ids' => $waiting]);
            }
            $mark = AuditedPeriod::query()->create([
                'conference_id' => $church->conference_id, 'church_id' => $church->id, 'period_id' => $period->id,
                'starts_on' => $period->starts_on->toDateString(), 'ends_on' => $period->ends_on->toDateString(),
                'auditor_id' => $actor->id, 'audited_at' => now(), 'note' => $note === null ? null : mb_substr(trim($note), 0, 1000),
                'status' => AuditedPeriod::AWAITING,
            ]);
            AuditLogger::record('audit_period.mark', $church->conference_id, $actor->id, 'church', $church->id, ['period_id' => $period->id]);
            // B23: the treasurers and pastors are told at the mark, since the lock applies from it.
            NotificationService::notify(self::treasurersOf($church)->merge(GiverMerges::pastors($church)), $church->conference_id, 'period_audited',
                ['church' => $church->name, 'period' => $period->label, 'name' => $actor->name], ['church_id' => $church->id, 'period_id' => $period->id]);
            // L342.1: the mark waits for the Executive Treasurer: whoever holds `audit.periods.approve`
            // in the conference (L347 F4), not the role's name.
            NotificationService::notify(PermissionHolders::ids((int) $church->conference_id, 'audit.periods.approve'), $church->conference_id, 'period_audit_awaiting',
                ['church' => $church->name, 'period' => $period->label, 'name' => $actor->name],
                ['church_id' => $church->id, 'period_id' => $period->id, 'audited_period_id' => $mark->id]);

            return $mark;
        });
    }

    /**
     * L342.1: the Executive Treasurer approves an awaiting mark; it is final from then on (B6).
     * Audited `audit_period.approve`; the auditor and the church's treasurers are told.
     */
    public static function approvePeriod(User $actor, int $id, ?string $note): AuditedPeriod
    {
        return self::decide($actor, $id, function (AuditedPeriod $mark) use ($actor, $note) {
            $mark->forceFill([
                'status' => AuditedPeriod::APPROVED, 'approved_by' => $actor->id, 'approved_at' => now(),
                'approve_note' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 1000),
            ])->save();

            return ['audit_period.approve', 'period_audit_approved', false];
        });
    }

    /**
     * L342.1: the Executive Treasurer returns an awaiting mark with a reason. The mark is kept for
     * the record (soft-deleted, `returned`), so its lock is lifted: every lock reads the live marks,
     * and the period is as it was just before the mark. The auditor may mark it again.
     */
    public static function returnPeriod(User $actor, int $id, string $reason): AuditedPeriod
    {
        return self::decide($actor, $id, function (AuditedPeriod $mark) use ($actor, $reason) {
            $mark->forceFill([
                'status' => AuditedPeriod::RETURNED, 'returned_by' => $actor->id, 'returned_at' => now(),
                'return_reason' => mb_substr(trim($reason), 0, 1000),
            ])->save();
            $mark->delete();

            // L347 F5: the district's pastors were told at the mark (B23) and their lock lifts too.
            return ['audit_period.return', 'period_audit_returned', true];
        });
    }

    /**
     * One decision on an awaiting mark, under the church's lock (B15), as the mark is made: `403`
     * without `audit.periods.approve`, `404` for an unknown mark (or another conference's), `409
     * not_pending {status}` once decided.
     *
     * @param  callable(AuditedPeriod): array{0: string, 1: string, 2: bool}  $apply  the change; answers the audit action, the notice and whether the district's pastors are told
     */
    private static function decide(User $actor, int $id, callable $apply): AuditedPeriod
    {
        if (! $actor->hasPermissionTo('audit.periods.approve')) {
            throw AppException::forbidden();
        }
        $found = AuditedPeriod::query()->withTrashed()->find($id) ?? throw AppException::notFound();

        return DB::transaction(function () use ($actor, $found, $apply) {
            self::lockChurch((int) $found->church_id);
            // L347 F6: a church removed since the mark still names it (no 500).
            $mark = AuditedPeriod::query()->withTrashed()->with(['church' => fn ($q) => $q->withTrashed(), 'period'])
                ->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($mark->status !== AuditedPeriod::AWAITING || $mark->trashed()) {
                throw new AppException(409, 'not_pending', details: ['status' => $mark->status]);
            }
            [$action, $notice, $pastors] = $apply($mark);
            AuditLogger::record($action, $mark->conference_id, $actor->id, 'church', $mark->church_id, ['period_id' => $mark->period_id, 'audited_period_id' => $mark->id]);
            $church = $mark->church;
            $told = collect([$mark->auditor_id])->merge(self::treasurersOf($church)->pluck('id'))
                ->merge($pastors ? GiverMerges::pastors($church)->pluck('id') : [])->map(fn ($id) => (int) $id)->unique()->values()->all();
            NotificationService::notify($told, $mark->conference_id, $notice,
                ['church' => $church->name, 'period' => (string) $mark->period?->label, 'name' => $actor->name],
                ['church_id' => $mark->church_id, 'period_id' => $mark->period_id, 'audited_period_id' => $mark->id]);

            return $mark;
        });
    }

    /**
     * The ids of the church's findings that are not settled (open, disputed, or accepted and not yet
     * applied) on reports whose Sabbath (or period start) falls in [$from, $to], oldest first.
     *
     * @return list<int>
     */
    public static function unsettledIn(Church $church, string $from, string $to): array
    {
        return AuditFinding::query()->with('submission.period')->where('church_id', $church->id)
            ->whereIn('status', [AuditFinding::OPEN, AuditFinding::ACCEPTED, AuditFinding::DISPUTED])
            ->orderBy('id')->get()
            ->filter(function (AuditFinding $f) use ($from, $to) {
                $day = GiverRows::sabbathOf($f->submission?->period);

                return $day !== null && $day >= $from && $day <= $to;
            })
            ->map(fn (AuditFinding $f) => (int) $f->id)->values()->all();
    }

    /**
     * L315.4: the church's treasury reports whose Sabbath falls in [$from, $to] that were sent and
     * are not final: waiting for the pastor, or returned and not sent again. Oldest first.
     *
     * @return list<int>
     */
    public static function weeksOpenIn(Church $church, string $from, string $to): array
    {
        $forms = TreasuryAccess::treasuryFormIds();
        if ($forms === []) {
            return [];
        }

        return Submission::query()->with('period')->where('church_id', $church->id)->whereIn('form_id', $forms)
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('status', 'submitted')->whereNull('finalised_at'))->orWhere('status', 'returned'))
            ->whereHas('period', fn ($p) => $p->where('ends_on', '>=', $from)->where('starts_on', '<=', $to))
            ->orderBy('id')->get()
            ->filter(function (Submission $s) use ($from, $to) {
                $day = GiverRows::sabbathOf($s->period);

                return $day !== null && $day >= $from && $day <= $to;
            })
            ->map(fn (Submission $s) => (int) $s->id)->values()->all();
    }

    /** B15: the mark and a finding's raise or confirmation are taken one at a time per church. */
    private static function lockChurch(int $churchId): void
    {
        Church::withTrashed()->whereKey($churchId)->lockForUpdate()->first(['id']);
    }

    /** L315.5.9: two cell values are the same when equal once numbers are written one way; null, "" and 0 differ. */
    private static function sameValue(mixed $a, mixed $b): bool
    {
        return self::normalised($a) === self::normalised($b);
    }

    private static function normalised(mixed $value): mixed
    {
        if (is_int($value) || is_float($value)) {
            return 'n:'.BigDecimal::of((string) $value)->stripTrailingZeros();
        }
        if (is_array($value)) {
            $out = array_map(fn ($v) => self::normalised($v), $value);
            if (! array_is_list($out)) {
                ksort($out);
            }

            return $out;
        }

        return $value;
    }

    /** The church's treasurer and assistant today (D63). */
    public static function treasurersOf(Church $church): Collection
    {
        return User::query()->where('status', 'approved')
            ->whereHas('postings', fn ($q) => $q->current()->where('church_id', $church->id))
            ->get(['id']);
    }

    /** An input cell of the report: `section.field` or `section.<row>.<column>` that is not calculated. */
    /** Whether the path is in a giving section of the finding's report (members' giving, D2). */
    /** A closed finding's outcome in words: L336.9, a correction whose row was gone says so. */
    public static function outcomeWords(AuditFinding $f): string
    {
        return __($f->outcome_reason === AuditFinding::REASON_ROW_REMOVED ? 'cuc.treasury.outcome_row_removed' : 'cuc.treasury.outcome_'.$f->outcome);
    }

    public static function isGivingPath(AuditFinding $f, string $path): bool
    {
        $definition = (array) ($f->submission?->formVersion?->definition ?? []);

        return in_array(explode('.', $path)[0], GivingAccess::givingSections($definition), true);
    }
}
