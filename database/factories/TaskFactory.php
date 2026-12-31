<?php

namespace Database\Factories;

use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => Str::ucfirst(fake()->words(4, true)),
            'description' => fake()->sentence(),
            'priority' => 'medium',
            'status' => 'todo',
            'due_date' => today()->addDays(3),
            'estimated_hours' => 4,
            'logged_hours' => 0,
        ];
    }

    /**
     * A completed task.
     */
    public function done(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'done', 'completed_at' => now()]);
    }
}
