<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveController extends Controller
{
    public function __construct(private LeaveService $leave) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $types = LeaveType::query()->where('is_active', true)->orderBy('name')->get();

        return view('leave.index', [
            'balances' => $types->filter->isLimited()->map(fn (LeaveType $type) => $this->leave->balanceFor($user, $type)->setRelation('leaveType', $type)),
            'requests' => LeaveRequest::query()->with('leaveType', 'approver:id,name')->where('user_id', $user->id)->latest()->paginate(10),
            'holidays' => Holiday::query()->whereYear('date', now()->year)->orderBy('date')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $types = LeaveType::query()->where('is_active', true)->orderBy('name')->get();

        return view('leave.create', [
            'types' => $types,
            'balances' => $types->mapWithKeys(fn (LeaveType $type) => [$type->id => $type->isLimited() ? $this->leave->balanceFor($user, $type)->remaining() : null]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = LeaveType::query()->find($request->input('leave_type_id'));

        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date' => ['required', 'date', 'after_or_equal:'.now()->subDays(30)->toDateString()],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'half_day' => ['nullable', 'in:first_half,second_half'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'attachment' => [$type?->requires_document ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('leave-attachments');
        }

        unset($data['attachment']);
        $leave = $this->leave->submit($request->user(), $data);

        return redirect()->route('leave.index')->with('success', "Request for {$leave->days} day(s) sent for approval.");
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $this->leave->cancel($leave, $request->user());

        return back()->with('success', 'Leave request cancelled.');
    }

    public function attachment(Request $request, LeaveRequest $leave): StreamedResponse
    {
        $user = $request->user();
        abort_unless($leave->attachment_path && ($leave->user_id === $user->id || $user->canManage($leave->user)), 403);

        return Storage::download($leave->attachment_path);
    }

    public function calendar(Request $request): View
    {
        $user = $request->user();
        $month = CarbonImmutable::parse($request->input('month', now()->format('Y-m')).'-01');
        $gridStart = $month->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);

        $scopeIds = $user->isAdmin()
            ? User::query()->pluck('id')
            : User::query()->where('department_id', $user->department_id)->pluck('id');

        $leave = LeaveRequest::query()
            ->with('user:id,name,avatar_path', 'leaveType:id,name,color')
            ->whereIn('user_id', $scopeIds)
            ->whereIn('status', ['approved', 'pending'])
            ->overlapping($gridStart->toDateString(), $gridEnd->toDateString())
            ->get();

        $holidays = Holiday::query()->whereBetween('date', [$gridStart->toDateString(), $gridEnd->toDateString()])->get()->keyBy(fn (Holiday $holiday) => $holiday->date->toDateString());

        $weeks = [];
        for ($date = $gridStart; $date->lte($gridEnd); $date = $date->addDay()) {
            $weeks[intdiv($gridStart->diffInDays($date), 7)][] = [
                'date' => $date,
                'holiday' => $holidays->get($date->toDateString()),
                'leave' => $leave->filter(fn (LeaveRequest $request) => $date->betweenIncluded($request->start_date, $request->end_date)),
            ];
        }

        return view('leave.calendar', ['month' => $month, 'weeks' => $weeks]);
    }
}
