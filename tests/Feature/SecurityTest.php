<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
            'super admin' => [Role::SuperAdmin, true],
            'HR admin' => [Role::HrAdmin, true],
            'department head' => [Role::DepartmentHead, true],
            'team lead' => [Role::TeamLead, true],
            'employee' => [Role::Employee, false],
        ];
    }

    #[DataProvider('shiftManagers')]
    public function test_only_admins_heads_and_leads_manage_shifts(Role $role, bool $allowed): void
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

    public function test_managers_and_admins_can_be_added_with_the_optional_fields_left_empty(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $empty = array_fill_keys(['employee_code', 'phone', 'birth_date', 'address', 'emergency_contact', 'job_title', 'department_id', 'manager_id', 'join_date', 'contract_hours', 'hourly_rate', 'password'], '');

        foreach (Role::cases() as $role) {
            $details = $this->newEmployee([...$empty, 'role' => $role->value, 'email' => "{$role->value}@example.com", 'assign_onboarding' => '1']);
            $this->actingAs($admin)->post(route('people.store'), $details)->assertSessionHasNoErrors()->assertRedirect();

            $person = User::query()->where('email', $details['email'])->sole();
            $this->assertSame($role, $person->role);
            $this->assertEquals(0, $person->hourly_rate);
            $this->assertEquals(40, $person->contract_hours);

            $this->actingAs($admin)->get(route('people.show', $person))->assertOk();
            $this->actingAs($admin)->put(route('people.update', $person), $details)->assertSessionHasNoErrors()->assertRedirect();
        }
    }

    public function test_the_error_page_shows_a_readable_message(): void
    {
        $this->view('errors.500')->assertSee('logged the problem')->assertDontSee('@section', false);
    }

    public function test_the_first_administrator_is_created_from_the_command_line(): void
    {
        $this->artisan('hr:create-admin', ['--name' => 'Asha Owner', '--email' => 'owner@example.com', '--no-interaction' => true])
            ->expectsOutputToContain('Temporary password')
            ->assertSuccessful();

        $this->assertSame(Role::SuperAdmin, User::query()->where('email', 'owner@example.com')->sole()->role);

        $this->artisan('hr:create-admin', ['--name' => 'Again', '--email' => 'owner@example.com', '--no-interaction' => true])->assertFailed();
    }

    public function test_a_chosen_password_is_applied_only_until_the_administrator_first_signs_in(): void
    {
        $setPassword = fn (string $email, string $password) => $this->artisan('hr:create-admin', ['--name' => 'Asha Owner', '--email' => $email, '--password' => $password, '--no-interaction' => true]);
        $this->artisan('hr:create-admin', ['--name' => 'Asha Owner', '--email' => 'owner@example.com', '--no-interaction' => true])->assertSuccessful();

        $setPassword('owner@example.com', 'short')->assertFailed();
        $setPassword('Owner@example.com', 'ChosenSecret2027')->doesntExpectOutputToContain('ChosenSecret2027')->assertSuccessful();
        $this->post(route('login.store'), ['email' => 'owner@example.com', 'password' => 'ChosenSecret2027'])->assertRedirect(route('dashboard'));

        $setPassword('owner@example.com', 'AnotherSecret2027')->assertFailed();
        $this->assertTrue(Hash::check('ChosenSecret2027', User::query()->where('email', 'owner@example.com')->sole()->password));

        $employee = User::factory()->create(['last_login_at' => null]);
        $setPassword($employee->email, 'AnotherSecret2027')->assertFailed();
        $this->assertTrue(Hash::check('password', $employee->fresh()->password));
    }

    public function test_a_manager_resets_a_forgotten_password_and_the_employee_is_signed_out(): void
    {
        config(['session.driver' => 'database']);
        $head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $employee = User::factory()->create(['department_id' => $this->department->id]);
        DB::table('sessions')->insert(['id' => 'old-device', 'user_id' => $employee->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($head)->post(route('people.password', $employee))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Temporary password'));

        $this->assertFalse(Hash::check('password', $employee->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $employee->id)->count());
        $this->assertSame(1, $employee->notifications()->count());
    }

    public function test_a_manager_can_choose_the_new_password(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $employee = User::factory()->create();

        $this->actingAs($admin)->post(route('people.password', $employee), ['password' => 'NewSecret2027', 'password_confirmation' => 'wrong'])->assertSessionHasErrors('password');
        $this->actingAs($admin)->post(route('people.password', $employee), ['password' => 'NewSecret2027', 'password_confirmation' => 'NewSecret2027'])->assertSessionHasNoErrors();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $employee->email, 'password' => 'NewSecret2027'])->assertRedirect(route('dashboard'));
    }

    public function test_only_someone_who_manages_the_person_can_reset_their_password(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $hr = User::factory()->hrAdmin()->create();
        $head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $lead = User::factory()->teamLead()->create(['department_id' => $this->department->id]);
        $employee = User::factory()->create(['department_id' => $this->department->id]);
        $otherTeam = User::factory()->create(['department_id' => Department::factory()->create()->id]);

        $this->actingAs($employee)->post(route('people.password', $lead))->assertForbidden();
        $this->actingAs($lead)->post(route('people.password', $head))->assertForbidden();
        $this->actingAs($head)->post(route('people.password', $otherTeam))->assertForbidden();
        $this->actingAs($hr)->post(route('people.password', $owner))->assertForbidden();
        $this->actingAs($lead)->post(route('people.password', $lead))->assertForbidden();

        $this->assertTrue(Hash::check('password', $employee->fresh()->password));
        $this->actingAs($head)->get(route('people.show', $employee))->assertSee('Reset password');
        $this->actingAs($employee)->get(route('people.show', $lead))->assertDontSee('Reset password');
    }

    public function test_changing_your_own_password_keeps_you_signed_in_here_only(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($user)->put(route('profile.password'), ['current_password' => 'password', 'password' => 'Brand1NewPass', 'password_confirmation' => 'Brand1NewPass'])
            ->assertSessionHasNoErrors();

        $this->assertFalse(DB::table('sessions')->where('id', 'phone')->exists());
        $this->assertTrue(Hash::check('Brand1NewPass', $user->fresh()->password));
    }

    public function test_the_add_employee_form_offers_posts_from_employee_up_to_manager(): void
    {
        $hr = User::factory()->hrAdmin()->create();

        $this->actingAs($hr)->get(route('people.create'))->assertOk()
            ->assertSeeInOrder(['Employee', 'Team Lead', 'Manager', 'HR Admin'])
            ->assertDontSee('value="super_admin"', false);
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
