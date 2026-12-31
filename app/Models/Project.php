<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'client', 'description', 'department_id', 'owner_id', 'start_date', 'due_date', 'status', 'priority'])]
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

    /**
     * Progress in percent, weighted by estimated hours (1 hour when no estimate).
     * Expects tasks to be loaded to avoid extra queries.
     */
    public function progress(): int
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
