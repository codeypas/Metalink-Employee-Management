<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'color', 'yearly_quota', 'is_paid', 'requires_document', 'carry_forward', 'is_active'])]
class LeaveType extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'yearly_quota' => 'float',
            'is_paid' => 'boolean',
            'requires_document' => 'boolean',
            'carry_forward' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * Types with no yearly quota (such as unpaid leave) are not limited by a balance.
     */
    public function isLimited(): bool
    {
        return $this->yearly_quota > 0;
    }
}
