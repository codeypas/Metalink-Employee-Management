<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'department_id', 'created_by', 'starts_at', 'ends_at', 'break_minutes', 'position', 'location',
    'notes', 'is_published',
])]
class Shift extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function swaps(): HasMany
    {
        return $this->hasMany(ShiftSwap::class);
    }

    public function isOpen(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Paid hours: shift length minus the unpaid break.
     */
    public function paidHours(): float
    {
        $minutes = $this->starts_at->diffInMinutes($this->ends_at) - $this->break_minutes;

        return round(max(0, $minutes) / 60, 2);
    }

    public function cost(): float
    {
        return round($this->paidHours() * (float) ($this->user?->hourly_rate ?? 0), 2);
    }
}
