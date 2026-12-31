<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ShiftChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $head;

    private User $employee;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(10, 0));
        $this->department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $this->employee = User::factory()->create(['department_id' => $this->department->id]);
        $this->shift = Shift::query()->create([
            'user_id' => $this->employee->id, 'department_id' => $this->department->id,
            'starts_at' => '2027-03-03 09:00', 'ends_at' => '2027-03-03 17:00', 'break_minutes' => 30, 'is_published' => true,
        ]);
    }

    private function requestChange(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->employee)->post(route('schedule.swap', $this->shift), [
            'type' => 'change', 'date' => '2027-03-03', 'start_time' => '12:00', 'end_time' => '20:00', 'reason' => 'Doctor in the morning', ...$overrides,
        ]);
    }

    public function test_an_employee_asks_for_new_times_and_the_manager_is_notified(): void
    {
        $this->requestChange()->assertSessionHasNoErrors();

        $request = ShiftSwap::query()->sole();
        $this->assertSame('change', $request->type);
        $this->assertSame('2027-03-03 12:00', $request->requested_starts_at->format('Y-m-d H:i'));
        $this->assertSame(1, $this->head->notifications()->count());
    }

    public function test_approving_a_change_moves_the_shift_to_the_new_times(): void
    {
        $this->requestChange();

        $this->actingAs($this->head)->post(route('approvals.swap', ShiftSwap::query()->sole()), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->shift->refresh();
        $this->assertSame('2027-03-03 12:00', $this->shift->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2027-03-03 20:00', $this->shift->ends_at->format('Y-m-d H:i'));
        $this->assertSame($this->employee->id, $this->shift->user_id);
        $this->assertSame(1, $this->employee->notifications()->count());
    }

    public function test_a_change_that_overlaps_another_shift_cannot_be_approved(): void
    {
        Shift::query()->create(['user_id' => $this->employee->id, 'department_id' => $this->department->id, 'starts_at' => '2027-03-03 18:00', 'ends_at' => '2027-03-03 22:00', 'break_minutes' => 0, 'is_published' => true]);
        $this->requestChange();

        $this->actingAs($this->head)->post(route('approvals.swap', ShiftSwap::query()->sole()), ['decision' => 'approve'])->assertSessionHasErrors('swap');

        $this->assertSame('09:00', $this->shift->refresh()->starts_at->format('H:i'));
    }

    public function test_requests_need_a_reason_and_valid_future_times(): void
    {
        $this->requestChange(['reason' => ''])->assertSessionHasErrors('reason');
        $this->requestChange(['date' => '2027-02-28'])->assertSessionHasErrors('date');
        $this->requestChange(['date' => '2027-03-01', 'start_time' => '08:00'])->assertSessionHasErrors('start_time');

        $this->assertSame(0, ShiftSwap::query()->count());
    }

    public function test_a_night_shift_end_rolls_into_the_next_morning(): void
    {
        $this->requestChange(['start_time' => '22:00', 'end_time' => '06:00'])->assertSessionHasNoErrors();

        $this->assertSame('2027-03-04 06:00', ShiftSwap::query()->sole()->requested_ends_at->format('Y-m-d H:i'));
    }

    public function test_people_can_only_request_changes_to_their_own_shifts(): void
    {
        $colleague = User::factory()->create(['department_id' => $this->department->id]);

        $this->actingAs($colleague)->post(route('schedule.swap', $this->shift), ['type' => 'drop', 'reason' => 'x'])->assertForbidden();
    }

    public function test_the_requester_can_withdraw_a_pending_request(): void
    {
        $this->requestChange();
        $request = ShiftSwap::query()->sole();

        $this->actingAs($this->head)->post(route('schedule.swap.cancel', $request))->assertForbidden();
        $this->actingAs($this->employee)->post(route('schedule.swap.cancel', $request))->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $request->refresh()->status);
        $this->requestChange()->assertSessionHasNoErrors();
    }

    public function test_the_schedule_and_home_offer_the_change_button(): void
    {
        $this->actingAs($this->employee)->get(route('schedule.index'))->assertOk()->assertSee('Request a shift change');
        $this->actingAs($this->employee)->get(route('dashboard'))->assertOk()->assertSee('Request a shift change');

        $this->requestChange();
        $this->actingAs($this->employee)->get(route('schedule.index'))->assertSee('My requests')->assertSee('Withdraw');
        $this->actingAs($this->employee)->get(route('dashboard'))->assertSee('Change requested');
    }
}
