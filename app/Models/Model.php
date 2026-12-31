<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Base model for the HR modules.
 */
abstract class Model extends EloquentModel
{
    use HasFactory;
}
