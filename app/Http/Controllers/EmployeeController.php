<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\LeaveType;
use App\Models\OnboardingItem;
use App\Models\User;
use App\Notifications\HrNotification;
use App\Services\LeaveService;
use App\Services\PerformanceService;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function __construct(private LeaveService $leave, private PerformanceService $performance) {}

    public function index(Request $request): View
    {
        $people = User::query()
            ->with('department:id,name,color')
            ->when(! $request->user()->isAdmin(), fn ($query) => $query->active())
            ->when($request->input('q'), fn ($query, $term) => $query->where(fn ($inner) => $inner
                ->whereLike('name', "%{$term}%")
                ->orWhereLike('email', "%{$term}%")
                ->orWhereLike('job_title', "%{$term}%")
                ->orWhereLike('employee_code', "%{$term}%")))
            ->when($request->integer('department'), fn ($query, $id) => $query->where('department_id', $id))
            ->when($request->input('status'), fn ($query, $status) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString();

        return view('people.index', [
            'people' => $people,
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, User $person): View
    {
        $viewer = $request->user();
        $canSeeDetails = $viewer->is($person) || $viewer->canManage($person);
        $person->load('department', 'manager', 'directReports:id,name,avatar_path,manager_id,job_title');

        $data = ['person' => $person, 'canSeeDetails' => $canSeeDetails];

        if ($canSeeDetails) {
            $person->load(['assets', 'documents', 'reviews.reviewer:id,name', 'kudosReceived.sender:id,name,avatar_path']);
            $data['balances'] = LeaveType::query()->where('is_active', true)->where('yearly_quota', '>', 0)->get()
                ->map(fn (LeaveType $type) => $this->leave->balanceFor($person, $type)->setRelation('leaveType', $type));
            $data['recentAttendance'] = AttendanceDay::query()->where('user_id', $person->id)->latest('work_date')->limit(10)->get();
            $data['score'] = $this->performance->monthlyScore($person);
        }

        return view('people.show', $data);
    }

    public function create(Request $request): View
    {
        return view('people.form', ['person' => new User(['status' => 'active', 'role' => Role::Employee, 'employment_type' => 'full_time', 'contract_hours' => 40]), ...$this->formData($request->user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $password = $data['password'] ?? Str::password(12);
        $person = User::query()->create([...$data, 'password' => $password, 'employee_code' => $data['employee_code'] ?? User::nextEmployeeCode()]);

        LeaveType::query()->where('is_active', true)->get()->each(fn (LeaveType $type) => $this->leave->balanceFor($person, $type));

        if ($request->boolean('assign_onboarding')) {
            $this->assignChecklist($person, $request->user());
        }

        ActivityLog::record('employee.created', $person);

        $message = "{$person->name} was added.";
        if (empty($data['password'])) {
            $message .= " Temporary password: {$password}";
        }

        return redirect()->route('people.show', $person)->with('success', $message);
    }

    public function edit(Request $request, User $person): View
    {
        $this->guardAccount($request->user(), $person);

        return view('people.form', ['person' => $person, ...$this->formData($request->user())]);
    }

    public function update(Request $request, User $person): RedirectResponse
    {
        $this->guardAccount($request->user(), $person);
        $data = $this->validated($request, $person);

        $newPassword = $data['password'] ?? null;
        unset($data['password']);

        if ($request->user()->is($person) && ($data['role'] !== $person->role->value || $data['status'] !== 'active')) {
            return back()->withErrors(['role' => 'You cannot change your own role or deactivate your own account.']);
        }

        $person->update($data);
        ActivityLog::record('employee.updated', $person, ['changes' => array_keys($person->getChanges())]);

        if ($newPassword) {
            $person->changePassword($newPassword, $request->user()->is($person) ? $request->session()->getId() : null);
            ActivityLog::record('employee.password_reset', $person);
        }

        return redirect()->route('people.show', $person)->with('success', 'Employee details saved.');
    }

    /**
     * A manager or admin sets a new password for someone who forgot theirs. Leaving it empty
     * generates a temporary password that is shown once. The person is signed out everywhere.
     */
    public function resetPassword(Request $request, User $person): RedirectResponse
    {
        $manager = $request->user();
        abort_unless($manager->canManage($person), 403, 'You cannot reset this person\'s password.');

        $data = $request->validate(['password' => ['nullable', 'confirmed', Password::defaults()]]);
        $password = $data['password'] ?? Str::password(12);

        $person->changePassword($password);
        ActivityLog::record('employee.password_reset', $person);
        $person->notify(new HrNotification('Password reset', "{$manager->name} reset your password. Change it from My profile.", route('profile.edit'), 'lock'));

        $message = "{$person->name}'s password was reset and they were signed out of all devices.";

        return back()->with('success', empty($data['password']) ? "{$message} Temporary password: {$password}" : $message);
    }

    public function export(): StreamedResponse
    {
        $people = User::query()->with('department', 'manager')->orderBy('name')->get();

        return Csv::download(
            'employees-'.now()->format('Y-m-d').'.csv',
            ['Code', 'Name', 'Email', 'Phone', 'Department', 'Job title', 'Role', 'Manager', 'Join date', 'Type', 'Status'],
            $people->map(fn (User $person) => [
                $person->employee_code, $person->name, $person->email, $person->phone, $person->department?->name, $person->job_title,
                $person->role->label(), $person->manager?->name, $person->join_date?->toDateString(), $person->employment_type, $person->status,
            ]),
        );
    }

    /**
     * Options for the add/edit employee form. Roles are limited to those the viewer may assign.
     *
     * @return array{departments: Collection<int, string>, managers: Collection<int, string>, roles: array<string, string>}
     */
    private function formData(User $viewer): array
    {
        return [
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'managers' => User::query()->active()->where('role', '!=', Role::Employee)->orderBy('name')->pluck('name', 'id'),
            'roles' => Role::assignableBy($viewer->role),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?User $person = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($person)],
            'employee_code' => ['nullable', 'string', 'max:30', Rule::unique('users', 'employee_code')->ignore($person)],
            'phone' => ['nullable', 'string', 'max:40'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact' => ['nullable', 'string', 'max:190'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')],
            'manager_id' => ['nullable', Rule::exists('users', 'id')->whereNull('deleted_at'), Rule::notIn(array_filter([$person?->id]))],
            'role' => ['required', Rule::in(array_keys(Role::assignableBy($request->user()->role)))],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'join_date' => ['nullable', 'date'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'contract_hours' => ['nullable', 'integer', 'between:1,80'],
            'hourly_rate' => ['nullable', 'numeric', 'between:0,10000'],
            'password' => ['nullable', 'string', Password::defaults()],
        ]);

        // These two are optional on the form, but the database always needs a number.
        $data['contract_hours'] ??= 40;
        $data['hourly_rate'] ??= 0;

        return $data;
    }

    /**
     * Only a super admin may change a super admin's account (password, role, status).
     */
    private function guardAccount(User $viewer, User $person): void
    {
        abort_if($person->role === Role::SuperAdmin && $viewer->role !== Role::SuperAdmin, 403, 'Only a super admin can edit this account.');
    }

    private function assignChecklist(User $person, User $assigner): void
    {
        foreach (OnboardingItem::DEFAULT_CHECKLIST as $index => $title) {
            $person->onboardingItems()->create([
                'title' => $title,
                'assigned_by' => $assigner->id,
                'due_date' => ($person->join_date ?? today())->copy()->addDays(min(14, $index + 1)),
            ]);
        }
    }
}
