<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\KudoController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectUpdateController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamAttendanceController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TimecardController;
use App\Http\Controllers\UnscheduledShiftController;
use App\Http\Controllers\WorkReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/search', SearchController::class)->middleware('throttle:live')->name('search');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::post('/notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');
    Route::get('/live', LiveController::class)->middleware('throttle:live')->name('live');
    Route::get('/notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');

    // Time clock
    Route::prefix('attendance')->name('attendance.')->controller(AttendanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/clock-in', 'clockIn')->name('clock-in');
        Route::post('/break/start', 'startBreak')->name('break.start');
        Route::post('/break/end', 'endBreak')->name('break.end');
        Route::post('/clock-out', 'clockOut')->name('clock-out');
        Route::post('/corrections', 'requestCorrection')->middleware('throttle:writes')->name('corrections.store');
    });

    // Unscheduled shifts: started by the employee, approved by a manager
    Route::prefix('unscheduled-shifts')->name('unscheduled-shifts.')->controller(UnscheduledShiftController::class)->group(function () {
        Route::post('/start', 'start')->middleware('throttle:writes')->name('start');
        Route::post('/finish', 'finish')->name('finish');
        Route::post('/{shift}/decide', 'decide')->middleware('can:manager')->name('decide');
    });

    // Scheduling
    Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule.index');
    Route::post('/schedule/shifts/{shift}/claim', [ScheduleController::class, 'claim'])->name('schedule.claim');
    Route::post('/schedule/shifts/{shift}/swap', [ScheduleController::class, 'requestSwap'])->middleware('throttle:writes')->name('schedule.swap');
    Route::post('/schedule/requests/{swap}/cancel', [ScheduleController::class, 'cancelSwap'])->name('schedule.swap.cancel');
    Route::get('/schedule/availability', [AvailabilityController::class, 'edit'])->name('schedule.availability');
    Route::put('/schedule/availability', [AvailabilityController::class, 'update'])->name('schedule.availability.update');
    Route::middleware('can:manage-shifts')->group(function () {
        Route::post('/schedule/shifts', [ScheduleController::class, 'store'])->name('schedule.store');
        Route::put('/schedule/shifts/{shift}', [ScheduleController::class, 'update'])->name('schedule.update');
        Route::delete('/schedule/shifts/{shift}', [ScheduleController::class, 'destroy'])->name('schedule.destroy');
        Route::post('/schedule/publish', [ScheduleController::class, 'publish'])->name('schedule.publish');
        Route::post('/schedule/copy-week', [ScheduleController::class, 'copyWeek'])->name('schedule.copy');
    });

    // Time off
    Route::get('/leave', [LeaveController::class, 'index'])->name('leave.index');
    Route::get('/leave/new', [LeaveController::class, 'create'])->name('leave.create');
    Route::post('/leave', [LeaveController::class, 'store'])->middleware('throttle:writes')->name('leave.store');
    Route::post('/leave/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');
    Route::get('/leave/calendar', [LeaveController::class, 'calendar'])->name('leave.calendar');
    Route::get('/leave/{leave}/attachment', [LeaveController::class, 'attachment'])->name('leave.attachment');

    // Work
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    Route::patch('/tasks/{task}/status', [TaskController::class, 'updateStatus'])->name('tasks.status');
    Route::post('/tasks/{task}/comments', [TaskController::class, 'comment'])->middleware('throttle:writes')->name('tasks.comment');
    Route::middleware('can:manager')->group(function () {
        Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::put('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
        Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    });

    Route::resource('projects', ProjectController::class)->except(['index', 'show'])->middleware('can:manager');
    Route::resource('projects', ProjectController::class)->only(['index', 'show']);
    Route::post('/projects/{project}/updates', [ProjectUpdateController::class, 'store'])->middleware('throttle:writes')->name('projects.updates.store');

    Route::get('/daily-reports', [DailyReportController::class, 'index'])->name('daily-reports.index');
    Route::post('/daily-reports', [DailyReportController::class, 'store'])->name('daily-reports.store');
    Route::post('/daily-reports/{dailyReport}/review', [DailyReportController::class, 'review'])->middleware('can:manager')->name('daily-reports.review');

    // People
    Route::get('/people', [EmployeeController::class, 'index'])->name('people.index');
    Route::middleware('can:admin')->group(function () {
        Route::get('/people/new', [EmployeeController::class, 'create'])->name('people.create');
        Route::post('/people', [EmployeeController::class, 'store'])->name('people.store');
        Route::get('/people/{person}/edit', [EmployeeController::class, 'edit'])->name('people.edit');
        Route::put('/people/{person}', [EmployeeController::class, 'update'])->name('people.update');
        Route::get('/people-export', [EmployeeController::class, 'export'])->name('people.export');
    });
    Route::get('/people/{person}', [EmployeeController::class, 'show'])->name('people.show');
    Route::get('/people/{person}/work-report', WorkReportController::class)->middleware('can:manager')->name('people.work-report');
    Route::post('/people/{person}/password', [EmployeeController::class, 'resetPassword'])->middleware(['can:manager', 'throttle:writes'])->name('people.password');

    Route::resource('departments', DepartmentController::class)->only(['index', 'show']);
    Route::resource('departments', DepartmentController::class)->only(['store', 'update', 'destroy'])->middleware('can:admin');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::post('/messages', [MessageController::class, 'store'])->middleware('throttle:writes')->name('messages.store');

    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::middleware('can:manager')->group(function () {
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });

    Route::get('/performance', [PerformanceController::class, 'index'])->name('performance.index');
    Route::get('/performance/{person}', [PerformanceController::class, 'show'])->name('performance.show');
    Route::post('/performance/{person}/reviews', [PerformanceController::class, 'storeReview'])->middleware('can:manager')->name('reviews.store');
    Route::post('/reviews/{review}/acknowledge', [PerformanceController::class, 'acknowledge'])->name('reviews.acknowledge');
    Route::post('/kudos', [KudoController::class, 'store'])->middleware('throttle:writes')->name('kudos.store');

    // Services
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('/documents', [DocumentController::class, 'store'])->middleware('throttle:writes')->name('documents.store');
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::patch('/onboarding/{item}', [OnboardingController::class, 'toggle'])->name('onboarding.toggle');
    Route::middleware('can:admin')->group(function () {
        Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
        Route::post('/onboarding/{person}/checklist', [OnboardingController::class, 'assignChecklist'])->name('onboarding.checklist');
        Route::delete('/onboarding/{item}', [OnboardingController::class, 'destroy'])->name('onboarding.destroy');
    });

    Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
    Route::middleware('can:admin')->group(function () {
        Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
        Route::put('/assets/{asset}', [AssetController::class, 'update'])->name('assets.update');
        Route::delete('/assets/{asset}', [AssetController::class, 'destroy'])->name('assets.destroy');
    });

    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('throttle:writes')->name('expenses.store');
    Route::get('/expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');
    Route::post('/expenses/{expense}/decide', [ExpenseController::class, 'decide'])->middleware('can:manager')->name('expenses.decide');

    Route::get('/helpdesk', [TicketController::class, 'index'])->name('tickets.index');
    Route::post('/helpdesk', [TicketController::class, 'store'])->middleware('throttle:writes')->name('tickets.store');
    Route::get('/helpdesk/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('/helpdesk/{ticket}/reply', [TicketController::class, 'reply'])->middleware('throttle:writes')->name('tickets.reply');
    Route::patch('/helpdesk/{ticket}', [TicketController::class, 'update'])->middleware('can:admin')->name('tickets.update');

    // Management
    Route::middleware('can:manager')->group(function () {
        Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('/approvals/leave/{leave}', [ApprovalController::class, 'decideLeave'])->name('approvals.leave');
        Route::post('/approvals/corrections/{correction}', [ApprovalController::class, 'decideCorrection'])->name('approvals.correction');
        Route::post('/approvals/swaps/{swap}', [ApprovalController::class, 'decideSwap'])->name('approvals.swap');
        Route::get('/leave/approvals', fn () => redirect()->route('approvals.index'))->name('leave.approvals');

        Route::prefix('team-attendance/{person}')->name('team-attendance.')->controller(TeamAttendanceController::class)->group(function () {
            Route::post('/clock-in', 'clockIn')->name('clock-in');
            Route::post('/break/start', 'startBreak')->name('break.start');
            Route::post('/break/end', 'endBreak')->name('break.end');
            Route::post('/clock-out', 'clockOut')->name('clock-out');
            Route::post('/status', 'status')->name('status');
            Route::post('/edit', 'edit')->name('edit');
        });
        Route::get('/timecards', [TimecardController::class, 'index'])->name('timecards.index');
        Route::post('/timecards/approve', [TimecardController::class, 'approve'])->name('timecards.approve');
        Route::get('/timecards/export', [TimecardController::class, 'export'])->name('timecards.export');

        Route::get('/analytics', AnalyticsController::class)->name('analytics.index');
    });

    Route::middleware('can:admin')->group(function () {
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/holidays', [HolidayController::class, 'store'])->name('holidays.store');
        Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
        Route::post('/leave-types', [LeaveTypeController::class, 'store'])->name('leave-types.store');
        Route::put('/leave-types/{leaveType}', [LeaveTypeController::class, 'update'])->name('leave-types.update');
    });
});
