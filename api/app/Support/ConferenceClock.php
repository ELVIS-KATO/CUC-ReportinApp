<?php

namespace App\Support;

use App\Support\Settings\Settings;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * "Now" and "today" in the conference timezone (D82, L6). Times are stored in UTC
 * (config app.timezone); periods, due dates, reminders and printed dates are calendar days of the
 * conference, setting `calendar.timezone`. With no conference given, the one in context is used,
 * else the first active conference.
 */
final class ConferenceClock
{
    public static function timezone(?int $conferenceId = null): string
    {
        return Settings::instance()->timezone($conferenceId);
    }

    public static function now(?int $conferenceId = null): Carbon
    {
        return Carbon::now(self::timezone($conferenceId));
    }

    /** Today's date (Y-m-d) in the conference timezone. */
    public static function today(?int $conferenceId = null): string
    {
        return self::now($conferenceId)->toDateString();
    }

    /** A calendar date (or date-time) read as the conference's local time. */
    public static function parse(string $date, ?int $conferenceId = null): Carbon
    {
        return Carbon::parse($date, self::timezone($conferenceId));
    }

    /**
     * The timezone the scheduler's daily times are read in: the first active conference's. Safe
     * on a fresh install (no tables yet): falls back to the app timezone.
     */
    public static function scheduleTimezone(): string
    {
        try {
            return self::timezone();
        } catch (Throwable) {
            return config('app.timezone') ?: 'UTC';
        }
    }
}
