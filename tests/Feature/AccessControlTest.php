<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_employees_can_sign_in_and_out(): void
    {
        $user = User::factory()->create(['email' => 'ravi@example.com']);

        $this->post(route('login.store'), ['email' => 'ravi@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_wrong_password_is_rejected(): void
    {
        User::factory()->create(['email' => 'ravi@example.com']);

        $this->post(route('login.store'), ['email' => 'ravi@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_employees_cannot_sign_in(): void
    {
        User::factory()->inactive()->create(['email' => 'gone@example.com']);

        $this->post(route('login.store'), ['email' => 'gone@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_employees_deactivated_while_signed_in_are_signed_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->update(['status' => 'inactive']);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_employees_cannot_open_manager_or_admin_pages(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['timecards.index', 'analytics.index', 'settings.index', 'people.create', 'projects.create'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
    }

    public function test_managers_cannot_open_admin_pages(): void
    {
        $this->actingAs(User::factory()->departmentHead()->create(['department_id' => Department::factory()->create()->id]));

        $this->get(route('analytics.index'))->assertOk();
        $this->get(route('settings.index'))->assertForbidden();
        $this->get(route('people.create'))->assertForbidden();
    }

    public function test_who_can_manage_whom(): void
    {
        $development = Department::factory()->create();
        $sales = Department::factory()->create();
        $admin = User::factory()->hrAdmin()->create();
        $head = User::factory()->departmentHead()->create(['department_id' => $development->id]);
        $lead = User::factory()->teamLead()->create(['department_id' => $development->id]);
        $developer = User::factory()->create(['department_id' => $development->id]);
        $seller = User::factory()->create(['department_id' => $sales->id]);

        $this->assertTrue($admin->canManage($head));
        $this->assertTrue($head->canManage($developer));
        $this->assertTrue($lead->canManage($developer));
        $this->assertFalse($lead->canManage($head));
        $this->assertFalse($head->canManage($seller));
        $this->assertFalse($head->canManage($admin));
        $this->assertFalse($developer->canManage($seller));
        $this->assertFalse($head->canManage($head));
    }

    public function test_employees_only_see_their_own_performance(): void
    {
        $department = Department::factory()->create();
        $employee = User::factory()->create(['department_id' => $department->id]);
        $colleague = User::factory()->create(['department_id' => $department->id]);

        $this->actingAs($employee)->get(route('performance.show', $employee))->assertOk();
        $this->actingAs($employee)->get(route('performance.show', $colleague))->assertForbidden();
    }

    public function test_private_details_are_hidden_from_colleagues(): void
    {
        $department = Department::factory()->create();
        $employee = User::factory()->create(['department_id' => $department->id]);
        $colleague = User::factory()->create(['department_id' => $department->id, 'emergency_contact' => 'Secret Person 555']);

        $this->actingAs($employee)->get(route('people.show', $colleague))->assertOk()->assertDontSee('Secret Person 555');
    }

    public function test_direct_messages_are_private_to_their_two_members(): void
    {
        [$first, $second, $outsider] = User::factory()->count(3)->create();
        $channel = Message::directChannel($first->id, $second->id);

        $this->actingAs($second)->get(route('messages.index', ['channel' => $channel]))->assertOk();
        $this->actingAs($outsider)->get(route('messages.index', ['channel' => $channel]))->assertForbidden();
        $this->actingAs($outsider)->postJson(route('messages.store'), ['channel' => $channel, 'body' => 'hi'])->assertForbidden();
    }
}
