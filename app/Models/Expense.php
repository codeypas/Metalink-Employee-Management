<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'title', 'category', 'amount', 'spent_on', 'description', 'receipt_path', 'status', 'approver_id',
    'decided_at', 'decision_note',
])]
class Expense extends Model
{
    public const CATEGORIES = ['travel' => 'Travel', 'meals' => 'Meals', 'client' => 'Client meeting', 'software' => 'Software', 'training' => 'Training', 'office' => 'Office supplies', 'other' => 'Other'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'spent_on' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
