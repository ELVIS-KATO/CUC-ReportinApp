<?php

namespace App\Services\Forms;

use App\Models\Form;
use App\Models\FormVersion;
use App\Models\Period;
use App\Models\Submission;
use App\Support\ConferenceClock;
use Carbon\Carbon;

/**
 * When a version applies and what each D45 choice touches (B4; API_CONTRACT.md "Impact").
 * Periods are always of the version's own cycle, not the form row's (the old appliesTo() read
 * `forms.cycle`, which is wrong for a version that changes the cycle).
 */
final class FormImpact
{
    /** The cycle a version is filled in: its own column once published, else its definition's. */
    public static function cycleOf(FormVersion $version, Form $form): string
    {
        return $version->cycle ?? ($version->definition['cycle'] ?? null) ?? $form->cycle;
    }

    /** The period of the cycle that has started and is the latest to have started (today's). */
    public static function currentPeriod(string $cycle, int $conferenceId): ?Period
    {
        return Period::query()->where('cycle', $cycle)
            ->where('starts_on', '<=', ConferenceClock::today($conferenceId))
            ->orderByDesc('starts_on')->first();
    }

    /** The first period of the cycle that has not started yet. */
    public static function nextPeriod(string $cycle, int $conferenceId): ?Period
    {
        return Period::query()->where('cycle', $cycle)
            ->where('starts_on', '>', ConferenceClock::today($conferenceId))
            ->orderBy('starts_on')->first();
    }

    /** Does the form have a published version already (else this is its first, L159)? */
    public static function isFirstVersion(Form $form, ?FormVersion $except = null): bool
    {
        return ! $form->versions()->whereNotNull('published_at')
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))->exists();
    }

    /**
     * The date a version applies from when it is published now:
     * - the first version of a form: from the start (the current period, L159);
     * - a later version: the current period when the owner chose it (D45), else the next period;
     * - and never before the definition's own `applies_from`.
     */
    public static function appliesFrom(Form $form, FormVersion $version, bool $currentPeriod): string
    {
        $cycle = self::cycleOf($version, $form);
        $today = ConferenceClock::today($form->conference_id);
        if (self::isFirstVersion($form, $version) || $currentPeriod) {
            $from = self::currentPeriod($cycle, $form->conference_id)?->starts_on?->toDateString() ?? $today;
        } else {
            $from = self::nextPeriod($cycle, $form->conference_id)?->starts_on?->toDateString()
                ?? Carbon::parse($today)->addDay()->toDateString();
        }
        $own = $version->definition['applies_from'] ?? null;

        return is_string($own) && $own > $from ? $own : $from;
    }

    /** The first generated period of the version's cycle starting on or after the date, or null. */
    public static function firstPeriodFrom(string $cycle, string $from): ?Period
    {
        return Period::query()->where('cycle', $cycle)->where('starts_on', '>=', $from)->orderBy('starts_on')->first();
    }

    /** @return array{id: int, label: string, starts_on: string}|null */
    public static function period(?Period $period): ?array
    {
        return $period ? ['id' => $period->id, 'label' => $period->label, 'starts_on' => $period->starts_on->toDateString()] : null;
    }

    /**
     * The D45 counts for publishing the version now (API_CONTRACT.md "Impact"): the open drafts,
     * returned and sent reports of the current period of the version's cycle.
     *
     * @return array<string, mixed>
     */
    public static function of(Form $form, FormVersion $version): array
    {
        $cycle = self::cycleOf($version, $form);
        $current = self::currentPeriod($cycle, $form->conference_id);
        $counts = ['draft' => 0, 'returned' => 0, 'sent' => 0];
        if ($current) {
            $rows = Submission::query()->where('form_id', $form->id)->where('period_id', $current->id)
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            foreach ($rows as $status => $n) {
                $bucket = match ($status) {
                    'draft' => 'draft',
                    'returned' => 'returned',
                    default => 'sent',
                };
                $counts[$bucket] += (int) $n;
            }
        }

        // The very drafts a publish with the current-period choice moves (B7), so the count is exact.
        $movable = $version->published_at === null ? VersionMove::movable($form, $version)->count() : 0;

        return [
            'first_version' => self::isFirstVersion($form, $version),
            'current_period' => self::period($current),
            'next_period' => self::period(self::nextPeriod($cycle, $form->conference_id)),
            'choices' => [
                'next_period' => ['drafts_moved' => 0, 'drafts_stay' => $counts['draft'], 'reports_unchanged' => $counts['sent']],
                'current_period' => ['drafts_moved' => $movable, 'returned_stay' => $counts['returned'], 'reports_unchanged' => $counts['sent']],
            ],
        ];
    }
}
