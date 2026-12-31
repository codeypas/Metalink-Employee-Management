<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Base model for the HR modules.
 */
abstract class Model extends EloquentModel
{
    use HasFactory;

    /**
     * Rows whose date falls between two days, both included. Use this instead of whereBetween with
     * date strings: SQLite stores dates with a time, so whereBetween silently drops the last day.
     *
     * @param  Builder<static>  $query
     */
    public function scopeBetweenDates(Builder $query, string $column, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where($column, '>=', $from->toDateString())
            ->where($column, '<', $to->copy()->addDay()->toDateString());
    }
}
