<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['from_user_id', 'to_user_id', 'badge', 'message'])]
class Kudo extends Model
{
    public const BADGES = ['star' => 'Star performer', 'team' => 'Team player', 'helper' => 'Helping hand', 'idea' => 'Great idea', 'client' => 'Client hero'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
