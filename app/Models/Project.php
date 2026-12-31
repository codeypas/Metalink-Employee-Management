<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'client', 'description', 'department_id', 'owner_id', 'start_date', 'due_date', 'status', 'priority', 'reported_progress'])]
class Project extends Model
{
    use HasFactory;

    public const STATUSES = ['planned', 'active', 'on_hold', 'completed'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'due_date' => 'date',
        ];
    }

    /**
     * Projects this person may open: all for admins, otherwise their department's and the ones they are a member of.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(fn (Builder $inner) => $inner
            ->where('department_id', $user->department_id)
            ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id)));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class);
    }

    /**
     * Project progress: what the team last reported, or the task-based figure until someone reports.
     */
    public function progress(): int
    {
        return $this->reported_progress ?? $this->taskProgress();
    }

    /**
     * Who may post daily updates and change status or progress: members, the owner,
     * admins, and managers of the project's department.
     */
    public function canBeUpdatedBy(User $user): bool
    {
        return $user->isAdmin()
            || $this->owner_id === $user->id
            || ($user->isManager() && $this->department_id === $user->department_id)
            || $this->members->contains($user);
    }

    /**
     * Progress in percent from tasks, weighted by estimated hours (1 hour when no estimate).
     * Expects tasks to be loaded to avoid extra queries.
     */
    public function taskProgress(): int
    {
        $tasks = $this->tasks;

        if ($tasks->isEmpty()) {
            return 0;
        }

        $weight = fn (Task $task) => (float) ($task->estimated_hours ?: 1);
        $total = $tasks->sum($weight);
        $done = $tasks->where('status', 'done')->sum($weight);

        return (int) round($done / $total * 100);
    }

    /**
     * At risk when overdue tasks exceed 20 percent, or the due date has passed while open.
     */
    public function isAtRisk(): bool
    {
        if ($this->status === 'completed') {
            return false;
        }

        if ($this->due_date && $this->due_date->isPast()) {
            return true;
        }

        $open = $this->tasks->where('status', '!=', 'done');

        if ($open->isEmpty()) {
            return false;
        }

        return $open->filter(fn (Task $task) => $task->isOverdue())->count() / max(1, $this->tasks->count()) > 0.2;
    }
}
