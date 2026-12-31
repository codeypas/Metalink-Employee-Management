<?php

namespace Database\Factories;

use App\Models\UnscheduledShift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnscheduledShift>
 */
class UnscheduledShiftFactory extends Factory
{
    /**
     * A finished two-hour shift that is waiting for approval.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'started_at' => now()->subHours(3),
            'ended_at' => now()->subHour(),
            'worked_seconds' => 2 * 3600,
            'reason' => fake()->sentence(),
            'status' => 'pending',
        ];
    }

    public function running(): static
    {
        return $this->state(['ended_at' => null, 'worked_seconds' => 0]);
    }

    public function approved(): static
    {
        return $this->state(['status' => 'approved']);
    }
}
