<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\SecondStep;
use App\Support\Access;
use App\Support\AuditCategories;
use Illuminate\Support\Collection;

/**
 * Reading the audit log (L243): whose entries a reader sees, and the rows as the audit log and the
 * security page (L251) answer them. No report content for non-recipients (L243.3, L256.14): the
 * free-text note or reason of a report action comes back `null`, its key listed in `redacted`,
 * unless the reader can open that report.
 */
final class AuditReader
{
    /** Report actions whose free text is hidden from readers who do not receive the report. */
    public const REDACTED = [
        'submission.return' => ['note', 'reason'],
        'submission.review_requested' => ['note', 'reason'],
        'submission.edit' => ['note', 'reason'],
        'edit_request.create' => ['note', 'reason'],
    ];

    /**
     * The reader's conference; a system owner sees every conference (null), or one with
     * `conference_id`. Anyone else asking for another conference is refused.
     *
     * @param  array<string, mixed>  $input
     */
    public static function scope(User $reader, array $input): ?int
    {
        $asked = isset($input['conference_id']) ? (int) $input['conference_id'] : null;
        if (in_array(Access::SYSTEM_OWNER, SecondStep::roleNames($reader), true)) {
            return $asked;
        }
        if ($asked !== null && $asked !== (int) $reader->conference_id) {
            throw AppException::forbidden();
        }

        return (int) $reader->conference_id;
    }

    /**
     * @param  Collection<int, AuditLog>  $entries  with `user` loaded
     * @return list<array<string, mixed>>
     */
    public static function rows(User $reader, Collection $entries): array
    {
        $readable = self::readableSubmissions($reader, $entries);

        return $entries->map(function (AuditLog $a) use ($readable) {
            [$meta, $redacted] = self::redact($a, $readable);

            return [
                'id' => $a->id,
                'at' => $a->created_at?->toIso8601String(),
                'action' => $a->action,
                'category' => AuditCategories::of($a->action),
                'user' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name] : null,
                'subject' => ['type' => $a->subject_type, 'id' => $a->subject_id],
                'ip' => $a->ip,
                'user_agent' => $a->user_agent,
                'meta' => $meta,
                'redacted' => $redacted,
            ];
        })->values()->all();
    }

    /**
     * @param  array<int, true>  $readable
     * @return array{0: mixed, 1: list<string>}
     */
    public static function redact(AuditLog $a, array $readable): array
    {
        $meta = $a->meta;
        $keys = self::REDACTED[$a->action] ?? [];
        if ($keys === [] || ! is_array($meta)) {
            return [$meta, []];
        }
        $submission = self::submissionOf($a);
        if ($submission !== null && isset($readable[$submission])) {
            return [$meta, []];
        }
        $hidden = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $meta)) {
                $meta[$key] = null;
                $hidden[] = $key;
            }
        }

        return [$meta, $hidden];
    }

    /**
     * The reports, among the entries' redactable ones, the reader can open (ReportScope, the same
     * rule as viewing the report). One query per page.
     *
     * @param  Collection<int, AuditLog>  $entries
     * @return array<int, true>
     */
    private static function readableSubmissions(User $reader, Collection $entries): array
    {
        $ids = $entries->map(fn (AuditLog $a) => self::submissionOf($a))->filter()->unique()->values();
        // D101 (L342.3, B29): the system owners read reports in the app; the audit log (the owner
        // portal's and the API's) keeps hiding report notes from them, so the portal stays free of
        // report content whatever conference the account is stored with.
        if ($ids->isEmpty() || $reader->conference_id === null || in_array(Access::SYSTEM_OWNER, SecondStep::roleNames($reader), true)) {
            return [];
        }

        return ReportScope::submissionsQuery($reader)->whereIn('submissions.id', $ids)->pluck('submissions.id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    private static function submissionOf(AuditLog $a): ?int
    {
        if (! isset(self::REDACTED[$a->action])) {
            return null;
        }
        if ($a->subject_type === 'submission') {
            return (int) $a->subject_id;
        }
        $id = $a->meta['submission_id'] ?? null;

        return is_numeric($id) ? (int) $id : null;
    }
}
