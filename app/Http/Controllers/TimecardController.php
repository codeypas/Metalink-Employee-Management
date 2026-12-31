<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimecardController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $records = $this->query($request, $from, $to)->with('user:id,name,avatar_path,department_id,hourly_rate', 'approver:id,name')->orderByDesc('work_date')->paginate(25)->withQueryString();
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
        $records = $this->query($request, $from, $to)->with('user.department')->get()->groupBy('user_id');
        $allowance = Setting::breakAllowanceSeconds();
        $currency = Setting::get('currency');

        return response()->streamDownload(function () use ($records, $allowance, $currency) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee code', 'Name', 'Department', 'Days worked', 'Hours worked', 'Overtime hours', 'Late days', 'Break overruns', 'Approved days', "Hourly rate ({$currency})", "Gross pay ({$currency})"]);

            foreach ($records as $days) {
                $user = $days->first()->user;
                $hours = $days->sum('worked_seconds') / 3600;
                $dailyContract = max(1, $user->contract_hours / 5);
                $overtime = $days->sum(fn (AttendanceDay $day) => max(0, $day->worked_seconds / 3600 - $dailyContract));

                fputcsv($out, [
                    $user->employee_code,
                    $user->name,
                    $user->department?->name,
                    $days->whereNotNull('clock_in_at')->count(),
                    round($hours, 2),
                    round($overtime, 2),
                    $days->where('is_late', true)->count(),
                    $days->filter(fn (AttendanceDay $day) => $day->break_seconds > $allowance)->count(),
                    $days->where('approval_status', 'approved')->count(),
                    $user->hourly_rate,
                    round($hours * (float) $user->hourly_rate, 2),
                ]);
            }

            fclose($out);
        }, "payroll-{$from->toDateString()}-to-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(Request $request): array
    {
        $from = CarbonImmutable::parse($request->input('from', now()->startOfWeek()->toDateString()))->startOfDay();
        $to = CarbonImmutable::parse($request->input('to', now()->endOfWeek()->toDateString()))->endOfDay();

        return [$from, $to->lessThan($from) ? $from->endOfDay() : $to];
    }

    /**
     * @return Builder<AttendanceDay>
     */
    private function query(Request $request, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $teamIds = User::query()->managedBy($request->user())
            ->when($request->integer('department'), fn ($query, $department) => $query->where('department_id', $department))
            ->pluck('id');

        return AttendanceDay::query()
            ->whereIn('user_id', $teamIds)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->when($request->integer('user'), fn ($query, $userId) => $query->where('user_id', $userId))
            ->when($request->input('status'), fn ($query, $status) => $query->where('approval_status', $status));
    }
}
