<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => Role::Employee,
            'job_title' => fake()->jobTitle(),
            'phone' => fake()->phoneNumber(),
            'join_date' => fake()->dateTimeBetween('-3 years', '-1 month'),
            'birth_date' => fake()->dateTimeBetween('-50 years', '-20 years'),
            'employment_type' => 'full_time',
            'hourly_rate' => fake()->randomElement([18, 22, 25, 30, 35, 40]),
            'contract_hours' => 40,
            'status' => 'active',
        ];
    }

    /**
     * Give the user a role.
     */
    public function role(Role $role): static
    {
        return $this->state(fn (array $attributes) => ['role' => $role]);
    }

    /**
     * A super administrator.
     */
    public function superAdmin(): static
    {
        return $this->role(Role::SuperAdmin);
    }

    /**
     * An HR administrator.
     */
    public function hrAdmin(): static
    {
        return $this->role(Role::HrAdmin);
    }

    /**
     * A department head.
     */
    public function departmentHead(): static
    {
        return $this->role(Role::DepartmentHead);
    }

    /**
     * A team lead.
     */
    public function teamLead(): static
    {
        return $this->role(Role::TeamLead);
    }

    /**
     * An employee who can no longer sign in.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'inactive']);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
