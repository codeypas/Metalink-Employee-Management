<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'category', 'user_id', 'uploaded_by', 'file_path', 'original_name', 'size', 'expires_on'])]
class Document extends Model
{
    public const CATEGORIES = ['policy' => 'Company policy', 'contract' => 'Contract', 'id' => 'ID and visa', 'certificate' => 'Certificate', 'payslip' => 'Payslip', 'other' => 'Other'];

    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
