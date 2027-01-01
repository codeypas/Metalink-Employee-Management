<?php

namespace Tests;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * A published shift, so the person can clock in.
     */
    protected function giveShift(User $user, string $start, string $end): Shift
    {
        return Shift::query()->create([
            'user_id' => $user->id, 'department_id' => $user->department_id, 'starts_at' => $start, 'ends_at' => $end, 'break_minutes' => 0, 'is_published' => true,
        ]);
    }
}
