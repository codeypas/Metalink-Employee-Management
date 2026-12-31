<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'reviewer_id', 'period', 'quality', 'productivity', 'teamwork', 'initiative', 'overall',
    'strengths', 'improvements', 'goals', 'status', 'acknowledged_at',
])]
class PerformanceReview extends Model
{
    protected function casts(): array
    {
        return [
            'overall' => 'float',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
