<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable([
    'name', 'email', 'password', 'employee_code', 'role', 'department_id', 'manager_id', 'job_title', 'phone',
    'join_date', 'birth_date', 'employment_type', 'hourly_rate', 'contract_hours', 'status', 'avatar_path',
    'address', 'emergency_contact', 'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'join_date' => 'date',
            'birth_date' => 'date',
            'last_login_at' => 'datetime',
            'hourly_rate' => 'decimal:2',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(User::class, 'manager_id');
    }

    public function attendanceDays(): HasMany
    {
        return $this->hasMany(AttendanceDay::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(Availability::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    public function dailyReports(): HasMany
    {
        return $this->hasMany(DailyReport::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class);
    }

    public function kudosReceived(): HasMany
    {
        return $this->hasMany(Kudo::class, 'to_user_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function onboardingItems(): HasMany
    {
        return $this->hasMany(OnboardingItem::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'assigned_to');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function isAdmin(): bool
    {
        return $this->role->isAdmin();
    }

    public function isManager(): bool
    {
        return $this->role->isManager();
    }

    public function canManageShifts(): bool
    {
        return $this->role->canManageShifts();
    }

    /**
     * Whether this user may approve, assign or review work for another user.
     * Nobody manages themselves, HR never manages the super admin, and managers
     * only manage lower-ranked people in their own department.
     */
    public function canManage(User $other): bool
    {
        if ($this->is($other)) {
            return false;
        }

        if ($this->isAdmin()) {
            return $this->role === Role::SuperAdmin || $other->role !== Role::SuperAdmin;
        }

        return $this->isManager()
            && $this->department_id !== null
            && $this->department_id === $other->department_id
            && $other->role->rank() < $this->role->rank();
    }

    /**
     * People who can approve this user's requests: their department head and team leads,
     * falling back to HR admins when the department has none.
     *
     * @return Collection<int, User>
     */
    public function approvers(): Collection
    {
        $managers = User::query()
            ->active()
            ->where('department_id', $this->department_id)
            ->whereIn('role', [Role::DepartmentHead->value, Role::TeamLead->value])
            ->whereKeyNot($this->id)
            ->get()
            ->filter(fn (User $manager) => $manager->canManage($this));

        if ($this->department_id && $managers->isNotEmpty()) {
            return $managers->values();
        }

        return User::query()
            ->active()
            ->whereIn('role', [Role::HrAdmin->value, Role::SuperAdmin->value])
            ->whereKeyNot($this->id)
            ->get();
    }

    /**
     * Everything on the Approvals page that waits for this manager's decision.
     */
    public function pendingApprovalCount(): int
    {
        $team = User::query()->managedBy($this)->whereKeyNot($this->id)->select('id');

        return LeaveRequest::query()->whereIn('user_id', $team)->where('status', 'pending')->count()
            + TimeCorrection::query()->whereIn('user_id', $team)->where('status', 'pending')->count()
            + ShiftSwap::query()->whereIn('requester_id', $team)->where('status', 'pending')->count()
            + UnscheduledShift::query()->whereIn('user_id', $team)->where('status', 'pending')->whereNotNull('ended_at')->count();
    }

    /**
     * Limit a user query to the people the viewer is allowed to manage or see.
     *
     * @param  Builder<User>  $query
     */
    public function scopeManagedBy(Builder $query, User $viewer): void
    {
        if ($viewer->role === Role::SuperAdmin) {
            return;
        }

        if ($viewer->isAdmin()) {
            $query->where(fn (Builder $inner) => $inner->where('role', '!=', Role::SuperAdmin->value)->orWhereKey($viewer->id));

            return;
        }

        if ($viewer->isManager() && $viewer->department_id) {
            $lowerRoles = collect(Role::cases())->filter(fn (Role $role) => $role->rank() < $viewer->role->rank())->map->value->all();

            $query->where(fn (Builder $inner) => $inner
                ->where(fn (Builder $team) => $team->where('department_id', $viewer->department_id)->whereIn('role', $lowerRoles))
                ->orWhereKey($viewer->id));

            return;
        }

        $query->whereKey($viewer->id);
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    /**
     * Set a new password and sign this person out everywhere else, so an old or leaked password
     * stops working at once. Pass the current session id to keep the person's own session.
     */
    public function changePassword(string $password, ?string $keepSessionId = null): void
    {
        $this->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))
                ->where('user_id', $this->id)
                ->when($keepSessionId, fn ($query, string $id) => $query->where('id', '!=', $id))
                ->delete();
        }
    }

    /**
     * Next free employee code, e.g. MLV-1001. Codes are compared numerically.
     */
    public static function nextEmployeeCode(): string
    {
        $highest = static::withTrashed()
            ->where('employee_code', 'like', 'MLV-%')
            ->pluck('employee_code')
            ->map(fn (string $code) => (int) Str::after($code, 'MLV-'))
            ->max();

        return 'MLV-'.max(1000, (int) $highest + 1);
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    public function firstName(): string
    {
        return explode(' ', $this->name)[0];
    }
}
