<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reminders for approvals and tasks still waiting (never after the action is done).
Schedule::command('notifications:remind')->dailyAt('08:00')->withoutOverlapping();

// Future-dated employee changes (job and working hours, manager, location, status) switch on when their date arrives.
Schedule::command('employees:apply-scheduled-changes')->dailyAt('00:15')->withoutOverlapping();

// Change notices to other Short apps (Short Ticketing): sent every minute, with retries; subscriptions that started or
// ended on their date are noticed hourly.
Schedule::command('apps:send-notices')->everyMinute()->withoutOverlapping(10)->onOneServer();
Schedule::command('apps:check-subscriptions')->hourlyAt(10)->withoutOverlapping()->onOneServer();
// Former employees' HR and payroll data is removed once its retention period has passed (config/retention.php).
Schedule::command('employees:purge-expired-data')->dailyAt('02:30')->withoutOverlapping()->onOneServer();
