<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'assigned_by', 'title', 'stage', 'due_date', 'completed_at'])]
class OnboardingItem extends Model
{
    public const DEFAULT_CHECKLIST = [
        'Sign employment contract',
        'Upload ID documents',
        'Add bank details for payroll',
        'Read the employee handbook',
        'Set up work email and accounts',
        'Receive laptop and equipment',
        'Meet your team and department head',
        'Complete first-week goals with your manager',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
