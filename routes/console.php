<?php

use App\Services\AttendanceService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('attendance:auto-close', function (AttendanceService $attendance) {
    $closed = $attendance->autoCloseForgottenDays();
    $this->info("Closed {$closed} forgotten clock-in(s).");
})->purpose('Clock out anyone still clocked in 24 hours after starting, at their scheduled end time');

Artisan::command('attendance:remind', function (AttendanceService $attendance) {
    $sent = $attendance->sendReminders();
    $this->info("Sent {$sent['clock_in']} clock-in and {$sent['clock_out']} clock-out reminder(s).");
})->purpose('Remind people who forgot to clock in for a shift or to clock out after it');

Schedule::command('attendance:remind')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('attendance:auto-close')->everyFifteenMinutes()->withoutOverlapping();
