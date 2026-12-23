<?php

use Illuminate\Support\Facades\Schedule;

// Phase 1: postings end on their date; a form version that applies today takes over the form row.
Schedule::command('postings:expire')->dailyAt('00:15')->timezone('Africa/Kampala');
Schedule::command('forms:apply-versions')->dailyAt('00:20')->timezone('Africa/Kampala');

Schedule::command('reports:notify-reminders')->dailyAt('06:30')->timezone('Africa/Kampala');
Schedule::command('reports:notify-overdue')->dailyAt('07:00')->timezone('Africa/Kampala');

// Idempotent: keeps the period calendar extending into next year forever.
Schedule::command('periods:generate')->monthly()->timezone('Africa/Kampala');

// iFastNet cron pattern: one system cron every minute runs `schedule:run`;
// this line drains the database queue (push notifications, exports) each tick.
Schedule::command('queue:work --stop-when-empty')->everyMinute()->withoutOverlapping();

Schedule::command('backup:run')->weeklyOn(0, '02:00')->timezone('Africa/Kampala');
Schedule::command('backup:remind')->dailyAt('08:00')->timezone('Africa/Kampala');

// Expired password-reset tokens: the broker deletes a token when it is used, never when it lapses.
Schedule::command('auth:clear-resets')->hourly();

// Failed jobs are kept a week for diagnosis, then pruned.
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:00')->timezone('Africa/Kampala');
