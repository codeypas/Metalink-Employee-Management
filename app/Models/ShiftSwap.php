<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['shift_id', 'requester_id', 'target_user_id', 'type', 'requested_starts_at', 'requested_ends_at', 'reason', 'status', 'reviewed_by', 'reviewed_at'])]
class ShiftSwap extends Model
{
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'requested_starts_at' => 'datetime',
            'requested_ends_at' => 'datetime',
        ];
    }

    /**
     * Plain-English name of the request, e.g. "Change times".
     */
    public function typeLabel(): string
    {
        return match ($this->type) {
            'change' => 'Change times',
            'swap' => 'Swap',
            'drop' => 'Give away',
            'claim' => 'Claim open shift',
            default => ucfirst($this->type),
        };
    }

    /**
     * One line describing what will happen if it is approved.
     */
    public function summary(): string
    {
        return match ($this->type) {
            'change' => 'New time: '.$this->requested_starts_at?->format('D j M, g:i A').' to '.$this->requested_ends_at?->format('g:i A'),
            'swap' => 'Swap with '.($this->targetUser?->name ?? 'a colleague'),
            'drop' => 'Becomes an open shift for the team to claim',
            'claim' => 'Takes this open shift',
            default => '',
        };
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
