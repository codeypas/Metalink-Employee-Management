<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulingTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $head;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(10, 0));
        $this->department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $this->employee = User::factory()->create(['department_id' => $this->department->id]);
    }

    public function test_managers_build_draft_shifts_and_publishing_notifies_the_team(): void
    {
        $this->actingAs($this->head)->post(route('schedule.store'), [
            'user_id' => $this->employee->id,
            'department_id' => $this->department->id,
            'date' => '2027-03-03',
            'start_time' => '09:00',
            'end_time' => '17:00',
            'break_minutes' => 60,
        ])->assertSessionHasNoErrors();

        $shift = Shift::query()->sole();
        $this->assertFalse($shift->is_published);
        $this->assertEquals(7.0, $shift->paidHours());

        $this->actingAs($this->head)->post(route('schedule.publish'), ['week' => '2027-03-01'])->assertSessionHasNoErrors();

        $this->assertTrue($shift->fresh()->is_published);
        $this->assertSame(1, $this->employee->notifications()->count());
    }

    public function test_overlapping_shifts_for_one_person_are_refused(): void
    {
        $payload = ['user_id' => $this->employee->id, 'department_id' => $this->department->id, 'date' => '2027-03-03', 'start_time' => '09:00', 'end_time' => '17:00', 'break_minutes' => 60];
        $this->actingAs($this->head)->post(route('schedule.store'), $payload)->assertSessionHasNoErrors();

        $this->actingAs($this->head)->post(route('schedule.store'), [...$payload, 'start_time' => '16:00', 'end_time' => '20:00'])->assertSessionHasErrors();

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_employees_cannot_create_shifts(): void
    {
        $this->actingAs($this->employee)->post(route('schedule.store'), [])->assertForbidden();
    }

    public function test_an_open_shift_can_be_claimed_and_approved(): void
    {
        $shift = Shift::query()->create(['department_id' => $this->department->id, 'starts_at' => '2027-03-06 10:00', 'ends_at' => '2027-03-06 15:00', 'break_minutes' => 30, 'is_published' => true]);

        $this->actingAs($this->employee)->post(route('schedule.claim', $shift))->assertSessionHasNoErrors();
        $swap = ShiftSwap::query()->sole();
        $this->actingAs($this->head)->post(route('approvals.swap', $swap), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->assertSame($this->employee->id, $shift->fresh()->user_id);
    }

    public function test_open_shifts_of_another_department_cannot_be_claimed(): void
    {
        $shift = Shift::query()->create(['department_id' => Department::factory()->create()->id, 'starts_at' => '2027-03-06 10:00', 'ends_at' => '2027-03-06 15:00', 'is_published' => true]);

        $this->actingAs($this->employee)->post(route('schedule.claim', $shift))->assertSessionHasErrors('shift');
    }

    public function test_an_approved_swap_moves_the_shift_to_the_colleague(): void
    {
        $colleague = User::factory()->create(['department_id' => $this->department->id]);
        $shift = Shift::query()->create(['user_id' => $this->employee->id, 'department_id' => $this->department->id, 'starts_at' => '2027-03-04 09:00', 'ends_at' => '2027-03-04 17:00', 'is_published' => true]);

        $this->actingAs($this->employee)->post(route('schedule.swap', $shift), ['type' => 'swap', 'target_user_id' => $colleague->id, 'reason' => 'Family event'])->assertSessionHasNoErrors();
        $this->actingAs($this->employee)->post(route('schedule.swap', $shift), ['type' => 'swap', 'target_user_id' => $colleague->id, 'reason' => 'Family event'])->assertSessionHasErrors('shift');
        $this->actingAs($this->head)->post(route('approvals.swap', ShiftSwap::query()->sole()), ['decision' => 'approve']);

        $this->assertSame($colleague->id, $shift->fresh()->user_id);
    }

    public function test_past_shifts_cannot_be_swapped(): void
    {
        $shift = Shift::query()->create(['user_id' => $this->employee->id, 'starts_at' => '2027-02-26 09:00', 'ends_at' => '2027-02-26 17:00', 'is_published' => true]);

        $this->actingAs($this->employee)->post(route('schedule.swap', $shift), ['type' => 'drop', 'reason' => 'Ill'])->assertSessionHasErrors('shift');
    }

    public function test_a_shift_published_on_save_shows_on_the_employees_dashboard_and_schedule(): void
    {
        $this->actingAs($this->head)->post(route('schedule.store'), [
            'user_id' => $this->employee->id, 'date' => '2027-03-03', 'start_time' => '14:00', 'end_time' => '20:00', 'break_minutes' => 30, 'publish' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Shift::query()->sole()->is_published);
        $this->assertSame(1, $this->employee->notifications()->count());
        $this->actingAs($this->employee)->get(route('dashboard'))->assertSee('2:00 PM');
        $this->actingAs($this->employee)->get(route('schedule.index'))->assertSee('2:00');
    }

    public function test_drafts_stay_hidden_from_the_employee_until_published(): void
    {
        $this->actingAs($this->head)->post(route('schedule.store'), [
            'user_id' => $this->employee->id, 'date' => '2027-03-03', 'start_time' => '14:00', 'end_time' => '20:00', 'break_minutes' => 30,
        ]);

        $this->actingAs($this->employee)->get(route('dashboard'))->assertSee('No upcoming shifts')->assertDontSee('2:00 PM');
        $this->actingAs($this->head)->get(route('schedule.index'))->assertSee('Staff cannot see drafts');

        $this->actingAs($this->head)->post(route('schedule.publish'), ['week' => '2027-03-01']);
        $this->actingAs($this->employee)->get(route('dashboard'))->assertSee('2:00 PM');
    }
}
