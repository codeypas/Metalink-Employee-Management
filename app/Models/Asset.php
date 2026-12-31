<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'name', 'asset_tag', 'category', 'serial_number', 'assigned_to', 'assigned_on', 'purchased_on', 'cost',
    'condition', 'status', 'notes',
])]
class Asset extends Model
{
    public const CATEGORIES = ['laptop' => 'Laptop', 'monitor' => 'Monitor', 'phone' => 'Phone', 'accessory' => 'Accessory', 'furniture' => 'Furniture', 'license' => 'Software license', 'other' => 'Other'];

    protected function casts(): array
    {
        return [
            'assigned_on' => 'date',
            'purchased_on' => 'date',
            'cost' => 'decimal:2',
        ];
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
