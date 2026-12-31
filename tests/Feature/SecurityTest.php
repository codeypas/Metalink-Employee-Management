<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(10, 0));
        $this->department = Department::factory()->create();
    }

    /**
     * @return array<string, array{Role, bool}>
     */
    public static function shiftManagers(): array
    {
        return [
            'HR admin' => [Role::HrAdmin, true],
            'department head' => [Role::DepartmentHead, true],
            'team lead' => [Role::TeamLead, true],
            'super admin' => [Role::SuperAdmin, false],
            'employee' => [Role::Employee, false],
        ];
    }

    #[DataProvider('shiftManagers')]
    public function test_only_hr_heads_and_leads_manage_shifts(Role $role, bool $allowed): void
    {
        $manager = User::factory()->role($role)->create(['department_id' => $this->department->id]);
        $employee = User::factory()->create(['department_id' => $this->department->id]);

        $response = $this->actingAs($manager)->post(route('schedule.store'), [
            'user_id' => $employee->id, 'department_id' => $this->department->id,
            'date' => '2027-03-03', 'start_time' => '09:00', 'end_time' => '17:00', 'break_minutes' => 60,
        ]);

        if ($allowed) {
            $response->assertSessionHasNoErrors();
            $this->assertSame(1, Shift::query()->count());
        } else {
            $response->assertForbidden();
            $this->assertSame(0, Shift::query()->count());
        }

        $this->actingAs($manager)->post(route('schedule.publish'), ['week' => '2027-03-01'])->assertStatus($allowed ? 302 : 403);
    }

    public function test_hr_admins_cannot_edit_or_create_super_admins(): void
    {
        $hr = User::factory()->hrAdmin()->create();
        $owner = User::factory()->superAdmin()->create();

        $this->actingAs($hr)->get(route('people.edit', $owner))->assertForbidden();
        $this->actingAs($hr)->put(route('people.update', $owner), ['name' => 'Taken over'])->assertForbidden();

        $this->actingAs($hr)->post(route('people.store'), $this->newEmployee(['role' => Role::SuperAdmin->value]))->assertSessionHasErrors('role');
        $this->assertSame(1, User::query()->where('role', Role::SuperAdmin)->count());
    }

    public function test_admins_add_an_employee_with_a_generated_id_and_temporary_password(): void
    {
        $hr = User::factory()->hrAdmin()->create();

        $this->actingAs($hr)->post(route('people.store'), $this->newEmployee())
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Temporary password'));

        $person = User::query()->where('email', 'new.starter@example.com')->sole();
        $this->assertSame(Role::Employee, $person->role);
        $this->assertMatchesRegularExpression('/^MLV-\d{4,}$/', $person->employee_code);
        $this->assertGreaterThan(0, $person->onboardingItems()->count());
    }

    public function test_admins_cannot_demote_or_deactivate_themselves(): void
    {
        $hr = User::factory()->hrAdmin()->create(['email' => 'hr@example.com']);

        $this->actingAs($hr)->put(route('people.update', $hr), $this->newEmployee(['email' => 'hr@example.com', 'role' => Role::Employee->value]))
            ->assertSessionHasErrors('role');

        $this->assertSame(Role::HrAdmin, $hr->fresh()->role);
    }

    public function test_leads_do_not_see_their_department_heads_timecards(): void
    {
        $head = User::factory()->departmentHead()->create(['department_id' => $this->department->id, 'name' => 'Helen Head']);
        $lead = User::factory()->teamLead()->create(['department_id' => $this->department->id, 'name' => 'Liam Lead']);
        User::factory()->create(['department_id' => $this->department->id, 'name' => 'Erin Employee']);

        $this->actingAs($lead)->get(route('timecards.index'))->assertOk()->assertSee('Erin Employee')->assertDontSee('Helen Head');
        $this->assertFalse($lead->canManage($head));
    }

    public function test_sign_in_attempts_are_rate_limited(): void
    {
        User::factory()->create(['email' => 'ravi@example.com']);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.store'), ['email' => 'ravi@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        }

        $this->post(route('login.store'), ['email' => 'ravi@example.com', 'password' => 'password'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_the_first_administrator_is_created_from_the_command_line(): void
    {
        $this->artisan('hr:create-admin', ['--name' => 'Asha Owner', '--email' => 'owner@example.com', '--no-interaction' => true])
            ->expectsOutputToContain('Temporary password')
            ->assertSuccessful();

        $this->assertSame(Role::SuperAdmin, User::query()->where('email', 'owner@example.com')->sole()->role);

        $this->artisan('hr:create-admin', ['--name' => 'Again', '--email' => 'owner@example.com', '--no-interaction' => true])->assertFailed();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function newEmployee(array $overrides = []): array
    {
        return [
            'name' => 'New Starter',
            'email' => 'new.starter@example.com',
            'department_id' => $this->department->id,
            'role' => Role::Employee->value,
            'status' => 'active',
            'employment_type' => 'full_time',
            'contract_hours' => 40,
            'join_date' => '2027-03-01',
            'assign_onboarding' => '1',
            ...$overrides,
        ];
    }
}
