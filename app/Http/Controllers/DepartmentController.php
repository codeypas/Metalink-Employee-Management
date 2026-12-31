<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('departments.index', [
            'departments' => Department::query()
                ->with(['head:id,name,avatar_path,job_title', 'users' => fn ($query) => $query->active()->select('id', 'name', 'avatar_path', 'department_id')->limit(200)])
                ->withCount(['users as headcount' => fn ($query) => $query->where('status', 'active'), 'projects as active_projects' => fn ($query) => $query->where('status', 'active')])
                ->orderBy('name')
                ->get(),
            'people' => User::query()->active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Department $department): View
    {
        $department->load(['head', 'users' => fn ($query) => $query->active()->orderBy('name'), 'projects.tasks:id,project_id,status,estimated_hours,due_date']);
        $memberIds = $department->users->pluck('id');

        return view('departments.show', [
            'department' => $department,
            'today' => AttendanceDay::query()->with('activeBreak')->whereIn('user_id', $memberIds)->whereDate('work_date', today())->get()->keyBy('user_id'),
            'openTasks' => Task::query()->whereIn('assignee_id', $memberIds)->where('status', '!=', 'done')->count(),
            'overdueTasks' => Task::query()->whereIn('assignee_id', $memberIds)->where('status', '!=', 'done')->whereDate('due_date', '<', today())->count(),
            'people' => User::query()->active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $department = Department::query()->create([...$data, 'slug' => Str::slug($data['name'])]);
        ActivityLog::record('department.created', $department);

        return back()->with('success', "{$department->name} department created.");
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->validated($request, $department));

        return back()->with('success', 'Department updated.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        if ($department->users()->exists()) {
            return back()->withErrors(['department' => 'Move the members to another department before deleting it.']);
        }

        $department->delete();

        return redirect()->route('departments.index')->with('success', 'Department deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments')->ignore($department)],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'description' => ['nullable', 'string', 'max:1000'],
            'head_user_id' => ['nullable', 'exists:users,id'],
        ]);
    }
}
