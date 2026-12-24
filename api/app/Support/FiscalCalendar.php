<?php

namespace App\Support;

use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;

/**
 * Fiscal years and Sabbath weeks from the calendar settings (L7). A change of the fiscal year start
 * applies from a date (the start of the next fiscal year under the old rule); the year that starts
 * on that date runs only to the first new start month after it (a short transition year), then
 * every year starts on the new month.
 */
final class FiscalCalendar
{
    /** First day of the fiscal year that contains $date. */
    public static function yearStart(string $date, int $conferenceId): CarbonImmutable
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $month = (int) Settings::defaultOf('calendar.fiscal_year_start_month');
        $floor = null;
        foreach (Settings::instance()->history('calendar.fiscal_year_start_month', $conferenceId) as $entry) {
            if ($entry['from'] === null || $entry['from'] <= $day->toDateString()) {
                $month = (int) $entry['value'];
                $floor = $entry['from'] === null ? null : CarbonImmutable::parse($entry['from']);
            }
        }
        $month = max(1, min(12, $month));
        $start = CarbonImmutable::create($day->month >= $month ? $day->year : $day->year - 1, $month, 1);

        return $floor !== null && $start->lt($floor) ? $floor : $start;
    }

    /** Last day of the fiscal year that starts on $start. */
    public static function yearEnd(CarbonImmutable $start, int $conferenceId): CarbonImmutable
    {
        // The next start is the start of the fiscal year containing the day a year later, unless a
        // change makes a year begin earlier than that.
        $next = self::yearStart($start->addYear()->toDateString(), $conferenceId);
        foreach (Settings::instance()->history('calendar.fiscal_year_start_month', $conferenceId) as $entry) {
            if ($entry['from'] !== null && $entry['from'] > $start->toDateString() && $entry['from'] < $next->toDateString()) {
                $next = CarbonImmutable::parse($entry['from']);
            }
        }

        return $next->subDay();
    }

    /**
     * [first day, last day] of the week that holds the Sabbath $sabbath. A week ends on its Sabbath
     * (`sunday`: Sunday to Sabbath) or the day after (`monday`: Monday to Sunday), by the rule in
     * force on that Sabbath; it starts the day after the previous week ends, so weeks never leave a
     * gap or overlap. The week a change takes effect is the transition week (S1): 8 days, Sunday to
     * Sunday, from `sunday` to `monday`; 6 days, Monday to Sabbath, from `monday` to `sunday`. A
     * change applies from the first day of that week (nextWeekStart), so the Sabbath it holds is the
     * first one on or after that date.
     */
    public static function week(CarbonImmutable $sabbath, int $conferenceId): array
    {
        return [self::weekEnd($sabbath->subWeek(), $conferenceId)->addDay(), self::weekEnd($sabbath, $conferenceId)];
    }

    /** The first day of the first week that starts after $today (Y-m-d), by the rules in force. */
    public static function nextWeekStart(string $today, int $conferenceId): string
    {
        $day = CarbonImmutable::parse($today)->startOfDay();
        $sabbath = $day->addDays((6 - $day->dayOfWeek + 7) % 7); // dayOfWeek: 0 Sunday … 6 Saturday
        while (true) {
            $start = self::week($sabbath, $conferenceId)[0];
            if ($start->toDateString() > $today) {
                return $start->toDateString();
            }
            $sabbath = $sabbath->addWeek();
        }
    }

    private static function weekEnd(CarbonImmutable $sabbath, int $conferenceId): CarbonImmutable
    {
        $rule = Settings::instance()->valueOn('calendar.week_start', $sabbath->toDateString(), $conferenceId);

        return $rule === 'monday' ? $sabbath->addDay() : $sabbath;
    }
}
