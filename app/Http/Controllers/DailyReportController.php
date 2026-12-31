<?php

namespace App\Http\Controllers;

use App\Models\DailyReport;
use App\Models\Task;
use App\Models\User;
use App\Notifications\HrNotification;
use App\Support\DateInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DailyReportController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $date = DateInput::date($request->input('date'), CarbonImmutable::today());
        $today = DailyReport::query()->where('user_id', $user->id)->whereDate('report_date', today())->first();

        $doneToday = Task::query()->where('assignee_id', $user->id)->whereDate('completed_at', today())->pluck('title');
        $openTasks = Task::query()->where('assignee_id', $user->id)->whereIn('status', ['todo', 'in_progress', 'review'])->orderBy('due_date')->limit(5)->pluck('title');

        $team = collect();
        $missing = collect();

        if ($user->isManager()) {
            $members = User::query()->managedBy($user)->active()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'avatar_path', 'job_title']);
            $team = DailyReport::query()->with('user:id,name,avatar_path,job_title', 'reviewer:id,name')->whereIn('user_id', $members->pluck('id'))->whereDate('report_date', $date)->get();
            $missing = $members->whereNotIn('id', $team->pluck('user_id'));
        }

        return view('daily-reports.index', [
            'today' => $today,
            'prefill' => [
                'completed' => $today?->completed ?? $doneToday->map(fn ($title) => "- {$title}")->implode("\n"),
                'planned' => $today?->planned ?? $openTasks->map(fn ($title) => "- {$title}")->implode("\n"),
            ],
            'history' => DailyReport::query()->with('reviewer:id,name')->where('user_id', $user->id)->latest('report_date')->limit(10)->get(),
            'team' => $team,
            'missing' => $missing,
            'date' => $date,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'completed' => ['required', 'string', 'max:5000'],
            'planned' => ['nullable', 'string', 'max:5000'],
            'blockers' => ['nullable', 'string', 'max:2000'],
            'mood' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $user = $request->user();
        DailyReport::query()->where('user_id', $user->id)->whereDate('report_date', today())->firstOr(
            fn () => new DailyReport(['user_id' => $user->id, 'report_date' => today()]),
        )->fill($data)->save();

        if (! empty($data['blockers'])) {
            $user->approvers()->each(fn (User $approver) => $approver->notify(new HrNotification('Blocker reported', "{$user->name}: {$data['blockers']}", route('daily-reports.index'), 'warning')));
        }

        return back()->with('success', 'Daily report submitted. Thank you!');
    }

    public function review(Request $request, DailyReport $dailyReport): RedirectResponse
    {
        abort_unless($request->user()->canManage($dailyReport->user), 403);
        $data = $request->validate(['review_comment' => ['nullable', 'string', 'max:1000']]);

        $dailyReport->update([...$data, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        if (! empty($data['review_comment'])) {
            $dailyReport->user->notify(new HrNotification('Feedback on your daily report', $data['review_comment'], route('daily-reports.index'), 'chat'));
        }

        return back()->with('success', 'Report reviewed.');
    }
}
