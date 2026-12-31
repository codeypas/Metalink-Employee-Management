<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\UnscheduledShift;
use App\Services\UnscheduledShiftService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Employees start and end an unscheduled shift; managers approve or reject it.
 */
class UnscheduledShiftController extends Controller
{
    public function __construct(private UnscheduledShiftService $shifts) {}

    public function start(Request $request): RedirectResponse
    {
        // Nobody can approve the super admin's hours, so they don't record any here.
        abort_if($request->user()->role === Role::SuperAdmin, 403);
        $data = $request->validate([
            'shift_reason' => ['required', 'string', 'max:500'],
            'work_mode' => ['required', 'in:office,remote,field'],
        ], [], ['shift_reason' => 'reason']);

        $shift = $this->shifts->start($request->user(), $data['shift_reason'], $data['work_mode'], $request->ip());

        return back()->with('success', "Unscheduled shift started at {$shift->started_at->format('g:i A')}. Your manager has been told.");
    }

    public function finish(Request $request): RedirectResponse
    {
        $data = $request->validate(['break_minutes' => ['nullable', 'integer', 'min:0', 'max:600']]);
        $this->shifts->finish($request->user(), (int) ($data['break_minutes'] ?? 0));

        return back()->with('success', 'Unscheduled shift ended and sent to your manager for approval.');
    }

    public function decide(Request $request, UnscheduledShift $shift): RedirectResponse
    {
        abort_unless($request->user()->canManage($shift->user), 403);
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time' => ['nullable', 'date_format:H:i', 'required_with:start_time'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
        ]);

        $shift = $data['decision'] === 'approve'
            ? $this->shifts->approve($shift, $request->user(), $this->correctedTimes($shift, $data))
            : $this->shifts->reject($shift, $request->user());

        return back()->with('success', "Unscheduled shift {$shift->status} for {$shift->user->name}.");
    }

    /**
     * Times the manager changed, on the day the shift started. An end before the start means the next morning.
     *
     * @param  array<string, mixed>  $data
     * @return array{started_at: CarbonImmutable, ended_at: CarbonImmutable, break_minutes: int}|null
     */
    private function correctedTimes(UnscheduledShift $shift, array $data): ?array
    {
        if (empty($data['start_time'])) {
            return null;
        }

        $day = CarbonImmutable::parse($shift->started_at->toDateString());
        $start = $day->setTimeFromTimeString($data['start_time']);
        $end = $day->setTimeFromTimeString($data['end_time']);

        return [
            'started_at' => $start,
            'ended_at' => $end->lessThanOrEqualTo($start) ? $end->addDay() : $end,
            'break_minutes' => (int) ($data['break_minutes'] ?? 0),
        ];
    }
}
