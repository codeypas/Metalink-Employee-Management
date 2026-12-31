<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $projects = Project::query()
            ->with('department:id,name,color', 'owner:id,name,avatar_path', 'members:id,name,avatar_path', 'tasks:id,project_id,status,estimated_hours,due_date')
            ->when(! $user->isAdmin(), fn ($query) => $query->where(fn ($inner) => $inner
                ->where('department_id', $user->department_id)
                ->orWhereHas('members', fn ($members) => $members->whereKey($user->id))))
            ->when($request->input('status'), fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("case status when 'active' then 0 when 'planned' then 1 when 'on_hold' then 2 else 3 end")
            ->orderBy('due_date')
            ->get();

        return view('projects.index', ['projects' => $projects]);
    }

    public function show(Request $request, Project $project): View
    {
        $user = $request->user();
        $project->load('department', 'owner', 'members', 'tasks.assignee:id,name,avatar_path');
        abort_unless($user->isAdmin() || $project->department_id === $user->department_id || $project->members->contains($user), 403);

        return view('projects.show', [
            'project' => $project,
            'columns' => collect(Task::STATUSES)->map(fn (string $label, string $status) => ['label' => $label, 'tasks' => $project->tasks->where('status', $status)]),
            'assignees' => User::query()->managedBy($user)->active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('projects.form', ['project' => new Project(['status' => 'active', 'priority' => 'medium']), ...$this->formData($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $project = Project::query()->create($data);
        $project->members()->sync($request->input('members', []));
        ActivityLog::record('project.created', $project);

        return redirect()->route('projects.show', $project)->with('success', 'Project created.');
    }

    public function edit(Request $request, Project $project): View
    {
        $this->guard($request->user(), $project);

        return view('projects.form', ['project' => $project->load('members'), ...$this->formData($request)]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->guard($request->user(), $project);
        $project->update($this->validated($request));
        $project->members()->sync($request->input('members', []));

        return redirect()->route('projects.show', $project)->with('success', 'Project updated.');
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->guard($request->user(), $project);
        $project->delete();

        return redirect()->route('projects.index')->with('success', 'Project deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Request $request): array
    {
        $user = $request->user();

        return [
            'departments' => Department::query()->when(! $user->isAdmin(), fn ($q) => $q->whereKey($user->department_id))->orderBy('name')->pluck('name', 'id'),
            'people' => User::query()->active()->orderBy('name')->get(['id', 'name', 'job_title']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'client' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['required', Rule::in(Project::STATUSES)],
            'priority' => ['required', Rule::in(array_keys(Task::PRIORITIES))],
            'members' => ['nullable', 'array'],
            'members.*' => ['exists:users,id'],
        ]);

        if (! $request->user()->isAdmin()) {
            $data['department_id'] = $request->user()->department_id;
        }

        unset($data['members']);

        return $data;
    }

    private function guard(User $user, Project $project): void
    {
        abort_unless($user->isAdmin() || ($user->isManager() && $project->department_id === $user->department_id), 403);
    }
}
