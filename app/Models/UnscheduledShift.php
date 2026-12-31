<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Extra work an employee starts when it is needed. A manager must approve it before it is paid.
 */
#[Fillable(['user_id', 'started_at', 'ended_at', 'break_seconds', 'worked_seconds', 'work_mode', 'reason', 'status', 'reviewed_by', 'reviewed_at'])]
class UnscheduledShift extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRunning(): bool
    {
        return $this->status === 'pending' && $this->ended_at === null;
    }

    /**
     * Set the end and break, and work out the paid time from them.
     */
    public function finishAt(CarbonInterface $endedAt, int $breakMinutes): static
    {
        return $this->fill([
            'ended_at' => $endedAt,
            'break_seconds' => $breakMinutes * 60,
            'worked_seconds' => max(0, (int) $this->started_at->diffInSeconds($endedAt) - $breakMinutes * 60),
        ]);
    }

    /**
     * @param  Builder<UnscheduledShift>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->where('status', 'pending')->whereNull('ended_at');
    }

    /**
     * Shifts this manager still has to decide on, including ones that are running now.
     *
     * @param  Builder<UnscheduledShift>  $query
     */
    public function scopeAwaitingDecisionBy(Builder $query, User $manager): void
    {
        $query->where('status', 'pending')
            ->whereIn('user_id', User::query()->managedBy($manager)->whereKeyNot($manager->id)->select('id'));
    }

    /**
     * Shifts that share any time with the given period. Rejected ones don't count.
     *
     * @param  Builder<UnscheduledShift>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('status', '!=', 'rejected')
            ->where('started_at', '<', $to)
            ->where(fn (Builder $inner) => $inner->whereNull('ended_at')->orWhere('ended_at', '>', $from));
    }
}
