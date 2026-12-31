<?php

use App\Services\AttendanceService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('attendance:auto-close', function (AttendanceService $attendance) {
    $closed = $attendance->autoCloseForgottenDays();
    $this->info("Closed {$closed} forgotten clock-in(s).");
})->purpose('Clock out employees who forgot to clock out on a previous day');

Schedule::command('attendance:auto-close')->hourly()->withoutOverlapping();
