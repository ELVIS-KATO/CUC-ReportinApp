<?php

use App\Support\ConferenceClock;
use Illuminate\Support\Facades\Schedule;

// Daily times are read in the conference timezone (D82, setting calendar.timezone).
$tz = ConferenceClock::scheduleTimezone();

// Phase 1: postings end on their date; a form version that applies today takes over the form row.
Schedule::command('postings:expire')->dailyAt('00:15')->timezone($tz);
Schedule::command('forms:apply-versions')->dailyAt('00:20')->timezone($tz);

// Phase 2: a church or district move whose date has come takes over the current placement columns
// (L17, L18). Hourly, so each conference's moves apply within the hour after its own midnight (L84).
Schedule::command('structure:apply-moves')->hourly();

Schedule::command('reports:notify-reminders')->dailyAt('06:30')->timezone($tz);
Schedule::command('reports:notify-overdue')->dailyAt('07:00')->timezone($tz);

// Idempotent: keeps the period calendar extending into next year forever.
Schedule::command('periods:generate')->monthly()->timezone($tz);

// iFastNet cron pattern: one system cron every minute runs `schedule:run`;
// this line drains the database queue (push notifications, exports) each tick.
Schedule::command('queue:work --stop-when-empty')->everyMinute()->withoutOverlapping();

Schedule::command('backup:run')->weeklyOn(0, '02:00')->timezone($tz);
Schedule::command('backup:remind')->dailyAt('08:00')->timezone($tz);

// Expired password-reset tokens: the broker deletes a token when it is used, never when it lapses.
Schedule::command('auth:clear-resets')->hourly();

// Failed jobs are kept a week for diagnosis, then pruned.
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:00')->timezone($tz);
