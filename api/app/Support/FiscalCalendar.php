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

    /** [first day, last day] of the week that holds the Sabbath $sabbath, by the week start in force then. */
    public static function week(CarbonImmutable $sabbath, int $conferenceId): array
    {
        $start = Settings::instance()->valueOn('calendar.week_start', $sabbath->subDays(6)->toDateString(), $conferenceId);

        return $start === 'monday'
            ? [$sabbath->subDays(5), $sabbath->addDay()]
            : [$sabbath->subDays(6), $sabbath];
    }
}
