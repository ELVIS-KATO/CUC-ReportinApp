<?php

namespace App\Services;

use App\Models\Period;
use App\Support\ConferenceClock;
use App\Support\FiscalCalendar;
use Carbon\CarbonImmutable;

/**
 * Creates reporting periods one year ahead (spec section 10, DESIGN 4.2, D59):
 *  - weekly:    one per Sabbath, number 1–53 = the Sabbath's index in its year, Sunday to Sabbath
 *               or Monday to Sunday (setting calendar.week_start, L7; the week a change takes
 *               effect is an 8- or 6-day transition week, FiscalCalendar::week), label "Sabbath 2 Jan 2027"
 *  - monthly:   calendar months
 *  - quarterly: calendar quarters
 *  - biannual:  January–June and July–December
 *  - annual:    one per fiscal year (setting calendar.fiscal_year_start_month, L7; January: 1 January
 *               to 31 December, label "Year 2027"); number 2 only for a second year starting in the
 *               same calendar year after a change of the start month
 * Each period's due_on is its end plus the cycle's `due_rule` reporting policy effective at the
 * period's start (D33, D34; code default 5 days). Idempotent: re-running never duplicates (the unique
 * key is conference+cycle+year+number) and never changes a period that exists.
 */
final class PeriodService
{
    public static function generate(int $conferenceId, ?int $throughYear = null): int
    {
        $now = ConferenceClock::now($conferenceId)->toImmutable();
        $throughYear ??= $now->year + 1;
        $created = 0;
        $make = function (string $cycle, int $year, int $number, CarbonImmutable $start, CarbonImmutable $end, string $label) use ($conferenceId, &$created) {
            $days = (int) (ReportingRules::cycleValue($conferenceId, $cycle, $start->toDateString(), 'due_rule')['days'] ?? 5);
            $created += self::make($conferenceId, $cycle, $year, $number, $start, $end, $end->addDays($days), $label);
        };

        for ($year = $now->year; $year <= $throughYear; $year++) {
            foreach (self::sabbaths($year) as $index => $sabbath) {
                [$weekStart, $weekEnd] = FiscalCalendar::week($sabbath, $conferenceId);
                $make('weekly', $year, $index + 1, $weekStart, $weekEnd, 'Sabbath '.$sabbath->format('j M Y'));
            }
            for ($month = 1; $month <= 12; $month++) {
                $start = CarbonImmutable::create($year, $month, 1);
                $make('monthly', $year, $month, $start, $start->endOfMonth()->startOfDay(), $start->format('F Y'));
            }
            for ($quarter = 1; $quarter <= 4; $quarter++) {
                $start = CarbonImmutable::create($year, ($quarter - 1) * 3 + 1, 1);
                $make('quarterly', $year, $quarter, $start, $start->addMonths(2)->endOfMonth()->startOfDay(), "Q{$quarter} {$year}");
            }
            foreach ([1 => [1, 6, 'January – June'], 2 => [7, 12, 'July – December']] as $half => [$startMonth, $endMonth, $name]) {
                $start = CarbonImmutable::create($year, $startMonth, 1);
                $make('biannual', $year, $half, $start, CarbonImmutable::create($year, $endMonth, 1)->endOfMonth()->startOfDay(), "{$name} {$year}");
            }
        }

        // Fiscal years from the one holding 1 January of this year.
        $start = FiscalCalendar::yearStart(CarbonImmutable::create($now->year, 1, 1)->toDateString(), $conferenceId);
        $previousYear = null;
        $number = 0;
        while ($start->year <= $throughYear) {
            $end = FiscalCalendar::yearEnd($start, $conferenceId);
            $number = $start->year === $previousYear ? $number + 1 : 1;
            $previousYear = $start->year;
            $make('annual', $start->year, $number, $start, $end, self::fiscalLabel($start, $end));
            $start = $end->addDay();
        }

        return $created;
    }

    /** "Year 2027" for a calendar year, "Year 2027/28" across two years, "Jan – Mar 2027" for a short year. */
    public static function fiscalLabel(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->month === 1 && $start->day === 1 && $end->month === 12 && $end->day === 31 && $start->year === $end->year) {
            return "Year {$start->year}";
        }
        if ($end->year > $start->year && $end->eq($start->addYear()->subDay())) {
            return 'Year '.$start->year.'/'.substr((string) $end->year, -2);
        }

        return $start->format('M').' – '.$end->format('M Y');
    }

    /** Every Saturday (the Sabbath) of a calendar year: 52, or 53 in some years. @return list<CarbonImmutable> */
    public static function sabbaths(int $year): array
    {
        $day = CarbonImmutable::create($year, 1, 1);
        $day = $day->addDays((6 - $day->dayOfWeek + 7) % 7); // dayOfWeek: 0 Sunday … 6 Saturday
        $out = [];
        while ($day->year === $year) {
            $out[] = $day;
            $day = $day->addWeek();
        }

        return $out;
    }

    private static function make(
        int $conferenceId,
        string $cycle,
        int $year,
        int $number,
        CarbonImmutable $startsOn,
        CarbonImmutable $endsOn,
        CarbonImmutable $dueOn,
        string $label,
    ): int {
        $exists = Period::withoutGlobalScope('conference')
            ->where('conference_id', $conferenceId)
            ->where('cycle', $cycle)->where('year', $year)->where('number', $number)
            ->exists();
        if ($exists) {
            return 0;
        }
        Period::create([
            'conference_id' => $conferenceId,
            'cycle' => $cycle,
            'year' => $year,
            'number' => $number,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'due_on' => $dueOn->toDateString(),
            'label' => $label,
        ]);

        return 1;
    }
}
