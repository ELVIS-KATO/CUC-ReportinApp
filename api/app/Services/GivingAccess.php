<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Church;
use App\Models\Submission;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Members' giving by name (D2, D47): sections a definition marks `personal_data: "giving"` are shown
 * only to the people in D2, and every allowed read writes one `giving.view` audit entry (never names
 * or amounts).
 */
final class GivingAccess
{
    public const MASK = '•••';

    /** @return list<string> keys of the sections that hold members' giving */
    public static function givingSections(array $definition): array
    {
        return array_values(array_map(
            fn ($s) => $s['key'],
            array_filter($definition['sections'] ?? [], fn ($s) => ($s['personal_data'] ?? null) === 'giving'),
        ));
    }

    public static function canViewSubmission(User $user, Submission $submission): bool
    {
        if (! $user->hasPermissionTo('giving.view')) {
            return false;
        }
        if ($submission->church_id) {
            $church = Church::query()->find($submission->church_id);

            return $church !== null && Gate::forUser($user)->allows('viewGiving', $church);
        }
        if ($submission->district_id && $user->currentDistrictIds()->contains((int) $submission->district_id)) {
            return true;
        }

        return $user->hasAnyRole(Access::GIVING_CONFERENCE_WIDE);
    }

    /** The request attribute that says this answer shows giving (G1: NoStoreGiving). */
    public const SHOWN = 'cuc.giving_shown';

    /**
     * Marks the current request as showing members' giving to the caller, so its answer carries
     * `Cache-Control: no-store` and no ETag (G1). record() calls it; a read that is not audited
     * again (the autosave's 30-minute dedupe) calls it directly.
     */
    public static function shown(): void
    {
        if (app()->bound('request')) {
            app('request')->attributes->set(self::SHOWN, true);
        }
    }

    public static function wasShown(Request $request): bool
    {
        return $request->attributes->get(self::SHOWN) === true;
    }

    /** One audit entry per request that showed giving (context: show, export_pdf, export_xlsx, history, preview, intervention). */
    public static function record(User $user, Submission $submission, string $context, int $rows = 0): void
    {
        self::shown();
        AuditLogger::record('giving.view', $submission->conference_id, $user->id, 'submission', $submission->id, [
            'church_id' => $submission->church_id, 'district_id' => $submission->district_id,
            'context' => $context, 'rows' => $rows,
        ]);
    }

    /**
     * L315.3: record() at most once an hour per reader, report and context (as the givers search),
     * for answers a screen asks for again and again (the findings). The answer is no-store either way.
     */
    public static function recordOnce(User $user, Submission $submission, string $context, int $rows = 0): void
    {
        self::shown();
        $seen = AuditLog::query()->where('user_id', $user->id)->where('action', 'giving.view')
            ->where('subject_type', 'submission')->where('subject_id', (string) $submission->id)
            ->where('meta->context', $context)->where('created_at', '>=', now()->subHour())->exists();
        if (! $seen) {
            self::record($user, $submission, $context, $rows);
        }
    }

    /** D69: keep amounts and totals but hide every member's name (fields/columns marked member_name). */
    public static function maskNames(array $definition, array $answers): array
    {
        foreach ($definition['sections'] ?? [] as $section) {
            if (($section['personal_data'] ?? null) !== 'giving' || ! isset($answers[$section['key']])) {
                continue;
            }
            $nameKeys = array_merge(
                array_map(fn ($c) => $c['key'], array_filter($section['columns'] ?? [], fn ($c) => ! empty($c['member_name']))),
                array_map(fn ($f) => $f['key'], array_filter($section['fields'] ?? [], fn ($f) => ! empty($f['member_name']))),
            );
            // Phase 11 (L302.4, D69): a `giver` cell is the member's name and gender; both are hidden.
            $giverKeys = array_map(fn ($c) => $c['key'], array_filter($section['columns'] ?? [], fn ($c) => ($c['type'] ?? null) === 'giver'));
            if ($giverKeys !== [] && is_array($answers[$section['key']])) {
                foreach ($answers[$section['key']] as $i => $row) {
                    foreach ($giverKeys as $key) {
                        if (is_array($row) && is_array($row[$key] ?? null) && empty($row[$key]['loose'])) {
                            $answers[$section['key']][$i][$key] = ['masked' => true, 'name' => self::MASK, 'gender' => self::MASK];
                        }
                    }
                }
            }
            array_walk_recursive($answers[$section['key']], function (&$value, $key) use ($nameKeys) {
                if (in_array($key, $nameKeys, true) && $value !== null && $value !== '') {
                    $value = self::MASK;
                }
            });
        }

        return $answers;
    }
}
