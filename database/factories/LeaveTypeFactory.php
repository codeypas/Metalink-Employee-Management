<?php

namespace Database\Factories;

use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LeaveType>
 */
class LeaveTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true).' leave',
            'code' => Str::upper(fake()->unique()->lexify('???')),
            'color' => fake()->hexColor(),
            'yearly_quota' => 12,
            'is_paid' => true,
            'requires_document' => false,
            'carry_forward' => false,
            'is_active' => true,
        ];
    }

    /**
     * A leave type without a yearly limit, such as unpaid leave.
     */
    public function unlimited(): static
    {
        return $this->state(fn (array $attributes) => ['yearly_quota' => 0, 'is_paid' => false]);
    }
}
