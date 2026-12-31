<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $view = $user->isManager() ? $request->input('view', 'mine') : 'mine';

        $query = Task::query()->with('project:id,name', 'assignee:id,name,avatar_path');

        if ($view === 'team') {
            $query->whereIn('assignee_id', User::query()->managedBy($user)->pluck('id'))
                ->when($request->integer('assignee'), fn ($q, $id) => $q->where('assignee_id', $id))
                ->when($request->integer('project'), fn ($q, $id) => $q->where('project_id', $id))
                ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
                ->when($request->boolean('overdue'), fn ($q) => $q->where('status', '!=', 'done')->whereDate('due_date', '<', today()));
        } else {
            $query->where('assignee_id', $user->id)
                ->where(fn ($q) => $q->where('status', '!=', 'done')->orWhere('completed_at', '>=', now()->subDays(7)));
        }

        $tasks = $query->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")->orderBy('due_date')->get();

        return view('tasks.index', [
            'view' => $view,
            'tasks' => $tasks,
            'columns' => collect(Task::STATUSES)->map(fn (string $label, string $status) => ['label' => $label, 'tasks' => $tasks->where('status', $status)]),
            'assignees' => User::query()->managedBy($user)->active()->orderBy('name')->pluck('name', 'id'),
            'projects' => $this->visibleProjects($user)->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, Task $task): View
    {
        $this->guardView($request->user(), $task);

        return view('tasks.show', [
            'task' => $task->load('project', 'assignee', 'assigner', 'comments.user'),
            'assignees' => User::query()->managedBy($request->user())->active()->orderBy('name')->pluck('name', 'id'),
            'projects' => $this->visibleProjects($request->user())->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $task = Task::query()->create([...$data, 'assigned_by' => $request->user()->id, 'status' => 'todo']);

        if ($task->assignee && ! $task->assignee->is($request->user())) {
            $task->assignee->notify(new HrNotification('New task assigned', "{$request->user()->name} assigned you: {$task->title}", route('tasks.show', $task), 'tasks'));
        }

        ActivityLog::record('task.created', $task);

        return back()->with('success', 'Task assigned.');
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $this->guardManage($request->user(), $task);
        $task->update($this->validated($request));

        return back()->with('success', 'Task updated.');
    }

    public function updateStatus(Request $request, Task $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($task->assignee_id === $user->id || $this->canManage($user, $task), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Task::STATUSES))],
            'blocked_reason' => ['nullable', 'required_if:status,blocked', 'string', 'max:500'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
        ]);

        $task->fill([
            'status' => $data['status'],
            'blocked_reason' => $data['status'] === 'blocked' ? $data['blocked_reason'] : null,
            'completed_at' => $data['status'] === 'done' ? ($task->completed_at ?? now()) : null,
            'logged_hours' => $task->logged_hours + (float) ($data['hours'] ?? 0),
        ])->save();

        if ($data['status'] === 'blocked' && $task->assigned_by && $task->assigned_by !== $user->id) {
            User::query()->find($task->assigned_by)?->notify(new HrNotification('Task blocked', "{$user->name} is blocked on: {$task->title}", route('tasks.show', $task), 'warning'));
        }

        return back()->with('success', "Task moved to {$task->statusLabel()}.");
    }

    public function comment(Request $request, Task $task): RedirectResponse
    {
        $this->guardView($request->user(), $task);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $task->comments()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);

        $recipient = $request->user()->id === $task->assignee_id ? $task->assigner : $task->assignee;
        $recipient?->notify(new HrNotification('New comment on a task', "{$request->user()->name} commented on {$task->title}", route('tasks.show', $task), 'chat'));

        return back()->with('success', 'Comment added.');
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        $this->guardManage($request->user(), $task);
        $task->delete();

        return redirect()->route('tasks.index', ['view' => 'team'])->with('success', 'Task deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'assignee_id' => ['required', 'exists:users,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'priority' => ['required', Rule::in(array_keys(Task::PRIORITIES))],
            'due_date' => ['nullable', 'date'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
        ]);

        $assignee = User::query()->findOrFail($data['assignee_id']);
        abort_unless($request->user()->is($assignee) || $request->user()->canManage($assignee), 403, 'You cannot assign tasks to this person.');

        return $data;
    }

    private function canManage(User $user, Task $task): bool
    {
        return $task->assigned_by === $user->id || ($task->assignee && $user->canManage($task->assignee));
    }

    private function guardManage(User $user, Task $task): void
    {
        abort_unless($user->isManager() && $this->canManage($user, $task), 403);
    }

    private function guardView(User $user, Task $task): void
    {
        $member = $task->project_id && $user->projects()->whereKey($task->project_id)->exists();
        abort_unless($task->assignee_id === $user->id || $this->canManage($user, $task) || $member, 403);
    }

    /**
     * @return Builder<Project>
     */
    private function visibleProjects(User $user)
    {
        return Project::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->where(fn ($inner) => $inner
                ->where('department_id', $user->department_id)
                ->orWhereHas('members', fn ($members) => $members->whereKey($user->id))))
            ->whereIn('status', ['planned', 'active', 'on_hold'])
            ->orderBy('name');
    }
}
