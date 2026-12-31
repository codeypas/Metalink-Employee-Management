<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Setting;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Support\Csv;
use App\Support\DateInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimecardController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $records = $this->query($request, $from, $to)->with('user:id,name,avatar_path,department_id,hourly_rate,role', 'approver:id,name', 'activeBreak')->orderByDesc('work_date')->paginate(25)->withQueryString();
        $allowance = Setting::breakAllowanceSeconds();

        $totals = $this->query($request, $from, $to)
            ->selectRaw('count(*) as days, sum(worked_seconds) as worked, sum(case when is_late then 1 else 0 end) as late, sum(case when break_seconds > ? then 1 else 0 end) as overruns, sum(case when approval_status = ? then 1 else 0 end) as pending', [$allowance, 'pending'])
            ->first();

        return view('timecards.index', [
            'records' => $records,
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'allowance' => $allowance,
            'people' => User::query()->managedBy($request->user())->orderBy('name')->pluck('name', 'id'),
            'departments' => $request->user()->isAdmin() ? Department::query()->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $manager = $request->user();

        $records = AttendanceDay::query()->with('user')->whereKey($data['ids'])->whereNotNull('clock_out_at')->get()
            ->filter(fn (AttendanceDay $day) => $manager->canManage($day->user));

        AttendanceDay::query()->whereKey($records->pluck('id'))->update([
            'approval_status' => 'approved',
            'approved_by' => $manager->id,
            'approved_at' => now(),
        ]);

        ActivityLog::record('timecards.approved', null, ['count' => $records->count()]);

        return back()->with('success', "Approved {$records->count()} timecard(s).");
    }

    /**
     * Payroll export: one row per employee with hours, overtime and gross pay for the range.
     */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $timecards = $this->query($request, $from, $to)->with('user.department')->get();
        $unscheduled = $request->input('status') === 'pending' ? collect() : UnscheduledShift::query()
            ->with('user.department')
            ->whereIn('user_id', $this->teamIds($request))
            ->when($request->integer('user'), fn ($query, $userId) => $query->where('user_id', $userId))
            ->where('status', 'approved')
            ->betweenDates('started_at', $from, $to)
            ->get();
        $allowance = Setting::breakAllowanceSeconds();
        $currency = Setting::get('currency');

        return Csv::download(
            "payroll-{$from->toDateString()}-to-{$to->toDateString()}.csv",
            ['Employee code', 'Name', 'Department', 'Days worked', 'Hours worked', 'Of which unscheduled', 'Overtime hours', 'Late days', 'Break overruns', 'Approved days', "Hourly rate ({$currency})", "Gross pay ({$currency})"],
            $timecards->toBase()->concat($unscheduled)->groupBy('user_id')->map(function (Collection $records) use ($allowance) {
                $user = $records->first()->user;
                $days = $records->whereInstanceOf(AttendanceDay::class);
                $extra = $records->whereInstanceOf(UnscheduledShift::class);
                $dailyContract = max(1, $user->contract_hours / 5);
                $secondsPerDay = $records->filter(fn ($record) => $record instanceof UnscheduledShift || $record->clock_in_at)
                    ->groupBy(fn ($record) => ($record instanceof UnscheduledShift ? $record->started_at : $record->work_date)->toDateString())
                    ->map(fn (Collection $day) => $day->sum('worked_seconds'));

                return [
                    $user->employee_code,
                    $user->name,
                    $user->department?->name,
                    $secondsPerDay->count(),
                    round($secondsPerDay->sum() / 3600, 2),
                    round($extra->sum('worked_seconds') / 3600, 2),
                    round($secondsPerDay->sum(fn (int $seconds) => max(0, $seconds / 3600 - $dailyContract)), 2),
                    $days->where('is_late', true)->count(),
                    $days->filter(fn (AttendanceDay $day) => $day->break_seconds > $allowance)->count(),
                    $days->where('approval_status', 'approved')->count(),
                    $user->hourly_rate,
                    round($records->sum(fn ($record) => Money::forTime($record->worked_seconds, (float) $user->hourly_rate)), 2),
                ];
            }),
        );
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(Request $request): array
    {
        $from = DateInput::date($request->input('from'), CarbonImmutable::now()->startOfWeek())->startOfDay();
        $to = DateInput::date($request->input('to'), CarbonImmutable::now()->endOfWeek())->endOfDay();

        return [$from, $to->lessThan($from) ? $from->endOfDay() : $to];
    }

    /**
     * @return Collection<int, int>
     */
    private function teamIds(Request $request): Collection
    {
        return User::query()->managedBy($request->user())
            ->when($request->integer('department'), fn ($query, $department) => $query->where('department_id', $department))
            ->pluck('id');
    }

    /**
     * @return Builder<AttendanceDay>
     */
    private function query(Request $request, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return AttendanceDay::query()
            ->whereIn('user_id', $this->teamIds($request))
            ->betweenDates('work_date', $from, $to)
            ->when($request->integer('user'), fn ($query, $userId) => $query->where('user_id', $userId))
            ->when($request->input('status'), fn ($query, $status) => $query->where('approval_status', $status));
    }
}
