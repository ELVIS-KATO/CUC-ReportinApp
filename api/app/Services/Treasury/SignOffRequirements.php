<?php

namespace App\Services\Treasury;

use App\Models\Attachment;
use App\Models\AuditedPeriod;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Phase 11 (L305.2, L305.4, L310.5): what a treasury report needs before the pastor confirms it
 * (`sign_off_requires`, the deposit slip), the Official Use record and the "Audited" mark, as
 * parts of the `sign_off` summary.
 */
final class SignOffRequirements
{
    /** @return list<string> the definition's conditions, e.g. `attachment:deposit_slips` */
    public static function conditions(array $definition): array
    {
        return array_values(array_filter((array) ($definition['sign_off_requires'] ?? []), 'is_string'));
    }

    /** The attachment fields named by the conditions (the slips' fields). @return list<string> */
    public static function slipFields(array $definition): array
    {
        $out = [];
        foreach (self::conditions($definition) as $condition) {
            if (str_starts_with($condition, 'attachment:')) {
                $out[] = substr($condition, strlen('attachment:'));
            }
        }

        return $out;
    }

    /** The first unmet condition's field, or null when all are met. */
    public static function firstMissing(Submission $submission): ?string
    {
        foreach (self::met($submission) as $row) {
            if (! $row['met']) {
                return substr($row['condition'], strlen('attachment:'));
            }
        }

        return null;
    }

    /** @return list<array{condition: string, met: bool}> */
    public static function met(Submission $submission): array
    {
        $definition = (array) ($submission->formVersion?->definition ?? []);
        $fields = self::slipFields($definition);
        if ($fields === []) {
            return [];
        }
        $present = Attachment::query()->where('submission_id', $submission->id)->whereIn('field_key', $fields)
            ->distinct()->pluck('field_key')->all();

        return array_map(fn (string $f) => ['condition' => 'attachment:'.$f, 'met' => in_array($f, $present, true)], $fields);
    }

    /**
     * summary() for many reports in a few queries (the pending list, L315.5.7).
     *
     * @param  list<Submission>  $submissions
     * @return array<int, array<string, mixed>> by submission id
     */
    public static function summaries(array $submissions): array
    {
        if ($submissions === []) {
            return [];
        }
        $list = new EloquentCollection($submissions);
        $list->loadMissing(['formVersion', 'form', 'period']);
        $present = Attachment::query()->whereIn('submission_id', $list->pluck('id')->all())->get(['submission_id', 'field_key'])
            ->groupBy('submission_id')->map(fn ($rows) => $rows->pluck('field_key')->map(fn ($k) => (string) $k)->unique()->values()->all());
        $recorderIds = $list->map(fn (Submission $s) => is_array($s->conference_receipt) ? ($s->conference_receipt['recorded_by'] ?? null) : null)->filter()->unique()->values()->all();
        $recorders = $recorderIds === [] ? collect() : User::query()->whereIn('id', $recorderIds)->get(['id', 'name'])->keyBy('id');
        $churches = $list->filter(fn (Submission $s) => $s->church_id !== null && self::isTreasury($s))->pluck('church_id')->unique()->values()->all();
        $marks = $churches === [] ? collect() : AuditedPeriod::query()->with(['auditor:id,name', 'period:id,label', 'approver:id,name'])->whereIn('church_id', $churches)
            ->orderBy('id')->get()->groupBy('church_id');
        $out = [];
        foreach ($list as $s) {
            $day = $s->church_id !== null && self::isTreasury($s) ? GiverRows::sabbathOf($s->period) : null;
            $mark = $day === null ? null : $marks->get($s->church_id, collect())
                ->first(fn (AuditedPeriod $m) => $m->starts_on->toDateString() <= $day && $m->ends_on->toDateString() >= $day);
            $out[(int) $s->id] = self::summaryOf($s, $present->get($s->id, []), fn (int $id) => $recorders->get($id), $mark);
        }

        return $out;
    }

    /**
     * The keys phase 11 adds to `sign_off` (only for forms that name a condition, a receipt or can be audited).
     *
     * @return array<string, mixed>
     */
    public static function summary(Submission $submission): array
    {
        $fields = self::slipFields((array) ($submission->formVersion?->definition ?? []));
        $present = $fields === [] ? [] : Attachment::query()->where('submission_id', $submission->id)->whereIn('field_key', $fields)
            ->distinct()->pluck('field_key')->map(fn ($k) => (string) $k)->all();

        return self::summaryOf($submission, $present, fn (int $id) => User::query()->find($id, ['id', 'name']), self::auditedPeriod($submission));
    }

    /**
     * @param  list<string>  $present  the attachment fields the report has
     * @param  callable(int): ?User  $person
     * @return array<string, mixed>
     */
    private static function summaryOf(Submission $submission, array $present, callable $person, ?AuditedPeriod $mark): array
    {
        $definition = (array) ($submission->formVersion?->definition ?? []);
        $requires = array_map(fn (string $f) => ['condition' => 'attachment:'.$f, 'met' => in_array($f, $present, true)], self::slipFields($definition));
        $hasReceipt = self::hasReceiptEntry($definition);
        if ($requires === [] && ! $hasReceipt && ! self::isTreasury($submission)) {
            return [];
        }
        $receipt = is_array($submission->conference_receipt) ? $submission->conference_receipt : null;
        $recorder = $receipt !== null && isset($receipt['recorded_by']) ? $person((int) $receipt['recorded_by']) : null;

        return [
            'requires' => $requires,
            'deposit_slip_missing' => collect($requires)->contains(fn ($r) => ! $r['met']),
            'conference_receipt' => $receipt === null ? null : [
                'received_by' => $receipt['received_by'] ?? null,
                'date' => $receipt['date'] ?? null,
                'receipt_no' => $receipt['receipt_no'] ?? null,
                'recorded_by' => $recorder ? ['id' => $recorder->id, 'name' => $recorder->name] : null,
                'recorded_at' => $receipt['recorded_at'] ?? null,
            ],
            // L342.1: the app shows whether the Executive Treasurer approved the mark; prints never do (D53).
            'audited' => $mark === null ? null : [
                'by' => $mark->auditor?->name, 'at' => $mark->audited_at?->toIso8601String(), 'period' => $mark->period?->label,
                'status' => (string) ($mark->status ?? AuditedPeriod::AWAITING),
                'approved' => $mark->approved_at === null ? null : ['by' => $mark->approver?->name, 'at' => $mark->approved_at->toIso8601String()],
            ],
        ];
    }

    /** Whether the definition has a `conference_receipt` sign-off entry (L305.4). */
    public static function hasReceiptEntry(array $definition): bool
    {
        foreach ($definition['sections'] ?? [] as $section) {
            if (($section['layout'] ?? null) !== 'sign_off') {
                continue;
            }
            foreach ($section['roles'] ?? $section['entries'] ?? [] as $entry) {
                if ((is_array($entry) ? ($entry['role'] ?? null) : $entry) === 'conference_receipt') {
                    return true;
                }
            }
        }

        return false;
    }

    /** The audited period the report's Sabbath (or its period's start) falls in, or null (L310.5). */
    public static function auditedPeriod(Submission $submission): ?AuditedPeriod
    {
        if ($submission->church_id === null || ! self::isTreasury($submission)) {
            return null;
        }

        return self::auditedOn((int) $submission->church_id, GiverRows::sabbathOf($submission->period));
    }

    /**
     * L319.1: the reports of the list that fall in an audited period of their church, in one query
     * (list rows and the full payload alike).
     *
     * @param  iterable<Submission>  $submissions
     * @return array<int, true> by submission id
     */
    public static function auditedIds(iterable $submissions): array
    {
        $list = collect($submissions)->filter(fn (Submission $s) => $s->church_id !== null && self::isTreasury($s))->values();
        if ($list->isEmpty()) {
            return [];
        }
        $marks = AuditedPeriod::query()->whereIn('church_id', $list->pluck('church_id')->unique()->values()->all())
            ->get(['id', 'church_id', 'starts_on', 'ends_on'])->groupBy('church_id');
        $out = [];
        foreach ($list as $s) {
            $day = GiverRows::sabbathOf($s->period);
            if ($day !== null && $marks->get($s->church_id, collect())
                ->contains(fn (AuditedPeriod $m) => $m->starts_on->toDateString() <= $day && $m->ends_on->toDateString() >= $day)) {
                $out[(int) $s->id] = true;
            }
        }

        return $out;
    }

    /** The church's audited period holding the day, or null (L315.4). */
    public static function auditedOn(int $churchId, ?string $day): ?AuditedPeriod
    {
        if ($day === null) {
            return null;
        }

        return AuditedPeriod::query()->with(['auditor:id,name', 'period:id,label', 'approver:id,name'])->where('church_id', $churchId)
            ->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->orderBy('id')->first();
    }

    /** @return array{by: ?string, at: ?string, period: ?string}|null */
    public static function audited(Submission $submission): ?array
    {
        $mark = self::auditedPeriod($submission);

        return $mark === null ? null : [
            'by' => $mark->auditor?->name, 'at' => $mark->audited_at?->toIso8601String(), 'period' => $mark->period?->label,
        ];
    }

    public static function isTreasury(Submission $submission): bool
    {
        return ($submission->form?->filler ?? null) === 'treasury';
    }
}
