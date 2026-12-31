<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_day_id', 'started_at', 'ended_at', 'type'])]
class BreakSession extends Model
{
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function attendanceDay(): BelongsTo
    {
        return $this->belongsTo(AttendanceDay::class);
    }

    public function durationSeconds(): int
    {
        return (int) $this->started_at->diffInSeconds($this->ended_at ?? now());
    }
}
