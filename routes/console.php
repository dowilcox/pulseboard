<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tasks:send-due-reminders')->hourly();
Schedule::command('automations:run-due-date')->hourly();
Schedule::command('tasks:send-overdue-reminders')->dailyAt('09:00');
Schedule::command('gitlab:sync-refs')->everyFifteenMinutes();
Schedule::command('tasks:process-recurring')->daily()->withoutOverlapping();
Schedule::command('notifications:send-emails')->everyFiveMinutes();
// MCP OAuth sign-in: drop revoked and expired OAuth tokens and codes (kept 7 days).
Schedule::command('passport:purge')->daily();
// MCP OAuth sign-in: delete self-registered clients that no user approved within a day.
Schedule::command('mcp:prune-oauth-clients')->daily();
