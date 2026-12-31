<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'department_id', 'created_by', 'starts_at', 'ends_at', 'break_minutes', 'position', 'location',
    'notes', 'is_published', 'clock_in_reminded_at',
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
            'clock_in_reminded_at' => 'datetime',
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

    /**
     * Values for the add/edit shift form on the schedule.
     *
     * @return array{id: int, user_id: int|string, date: string, start_time: string, end_time: string, break_minutes: int, position: ?string, location: ?string, notes: ?string, is_published: bool, publish: bool}
     */
    public function formPayload(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id ?? '',
            'date' => $this->starts_at->toDateString(),
            'start_time' => $this->starts_at->format('H:i'),
            'end_time' => $this->ends_at->format('H:i'),
            'break_minutes' => $this->break_minutes,
            'position' => $this->position,
            'location' => $this->location,
            'notes' => $this->notes,
            'is_published' => $this->is_published,
            'publish' => $this->is_published,
        ];
    }

    /**
     * Days before today are history: their shifts can no longer be added, changed, removed or published.
     */
    /**
     * What the "Request a shift change" window needs to open for this shift.
     *
     * @return array{id: int, label: string, date: string, start: string, end: string}
     */
    public function requestPayload(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->starts_at->format('D j M, g:i A').' to '.$this->ends_at->format('g:i A'),
            'date' => $this->starts_at->toDateString(),
            'start' => $this->starts_at->format('H:i'),
            'end' => $this->ends_at->format('H:i'),
        ];
    }

    public static function isPastDay(CarbonInterface $date): bool
    {
        return $date->copy()->startOfDay()->lessThan(today());
    }

    public function isLocked(): bool
    {
        return self::isPastDay($this->starts_at);
    }
}
