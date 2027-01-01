<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\UnscheduledShift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnscheduledShiftTest extends TestCase
{
    use RefreshDatabase;

    private User $head;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 3)->setTime(18, 0));
        $department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $department->id]);
        $this->employee = User::factory()->create(['department_id' => $department->id, 'name' => 'Ravi Thapa', 'hourly_rate' => 12]);
    }

    private function start(): void
    {
        $this->actingAs($this->employee)->post(route('unscheduled-shifts.start'), ['shift_reason' => 'Covering for Sam', 'work_mode' => 'office'])->assertSessionHasNoErrors();
    }

    private function timecard(string $in, ?string $out): AttendanceDay
    {
        return AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => today(), 'clock_in_at' => today()->setTimeFromTimeString($in), 'clock_out_at' => $out ? today()->setTimeFromTimeString($out) : null]);
    }

    public function test_an_employee_works_an_unscheduled_shift_and_the_manager_approves_it(): void
    {
        $this->timecard('09:00', '17:00');
        $this->get(route('login'));
        $this->actingAs($this->employee)->get(route('dashboard'))->assertSee('Start unscheduled shift');
        $this->start();
        $this->actingAs($this->head)->get(route('dashboard'))->assertSee('Covering for Sam')->assertSee('Working now');

        $this->travel(150)->minutes();
        $this->actingAs($this->employee)->post(route('unscheduled-shifts.finish'), ['break_minutes' => 30])->assertSessionHasNoErrors();
        $shift = UnscheduledShift::query()->sole();
        $this->assertSame(2 * 3600, $shift->worked_seconds);
        $this->assertSame(1, $this->head->pendingApprovalCount());

        foreach (['dashboard', 'approvals.index'] as $page) {
            $this->actingAs($this->head)->get(route($page))->assertSee('6:00 PM')->assertSee('8:30 PM')->assertSee('2h 00m');
        }

        $this->actingAs($this->employee)->get(route('dashboard'))->assertSee('£0.00');
        $this->actingAs($this->head)->post(route('unscheduled-shifts.decide', $shift), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->assertSame('approved', $shift->refresh()->status);
        $this->assertSame($this->head->id, $shift->reviewed_by);
        $this->assertSame(2, $this->head->notifications()->count());
        $this->assertSame(1, $this->employee->notifications()->count());
        $this->actingAs($this->employee)->get(route('dashboard'))->assertSee('£24.00');
    }

    public function test_only_one_clock_can_run_at_a_time(): void
    {
        $this->start();
        $this->post(route('unscheduled-shifts.start'), ['shift_reason' => 'Again', 'work_mode' => 'office'])->assertSessionHasErrors('unscheduled_shift');
        $this->travel(5)->minutes();
        $this->post(route('attendance.clock-in'))->assertSessionHasErrors('attendance');
        $this->travel(5)->minutes();
        $this->post(route('unscheduled-shifts.finish'))->assertSessionHasNoErrors();
        $this->giveShift($this->employee, now()->addMinutes(30)->toDateTimeString(), now()->addHours(8)->toDateTimeString());
        $this->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
        $this->post(route('unscheduled-shifts.start'), ['shift_reason' => 'Again', 'work_mode' => 'office'])->assertSessionHasErrors('unscheduled_shift');
        $this->assertSame(1, UnscheduledShift::query()->count());
    }

    public function test_a_manager_corrects_the_times_of_a_shift_someone_forgot_to_end(): void
    {
        $this->start();
        $shift = UnscheduledShift::query()->sole();
        $this->travel(14)->hours();

        $this->actingAs($this->head)->post(route('unscheduled-shifts.decide', $shift), ['decision' => 'approve'])->assertSessionHasErrors('unscheduled_shift');
        $this->post(route('unscheduled-shifts.decide', $shift), ['decision' => 'approve', 'start_time' => '18:00', 'end_time' => '01:00', 'break_minutes' => 60])->assertSessionHasNoErrors();

        $this->assertSame('2027-03-04 01:00', $shift->refresh()->ended_at->format('Y-m-d H:i'));
        $this->assertSame(6 * 3600, $shift->worked_seconds);
    }

    public function test_the_same_hours_are_never_paid_twice(): void
    {
        $this->timecard('09:00', '16:00');
        $shift = UnscheduledShift::factory()->create(['user_id' => $this->employee->id]);

        $this->actingAs($this->head)->post(route('unscheduled-shifts.decide', $shift), ['decision' => 'approve'])->assertSessionHasErrors('unscheduled_shift');
        $this->assertSame('pending', $shift->refresh()->status);

        $this->post(route('team-attendance.edit', $this->employee), ['date' => today()->toDateString(), 'clock_in' => '09:00', 'clock_out' => '17:30', 'break_minutes' => 0])->assertSessionHasErrors('attendance');
    }

    public function test_only_a_manager_of_the_employee_can_decide_and_only_once(): void
    {
        $shift = UnscheduledShift::factory()->create(['user_id' => $this->employee->id]);
        $outsider = User::factory()->departmentHead()->create(['department_id' => Department::factory()->create()->id]);
        $url = route('unscheduled-shifts.decide', $shift);

        $this->actingAs($this->employee)->post($url, ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($outsider)->post($url, ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->head)->post($url, ['decision' => 'reject'])->assertSessionHasNoErrors();
        $this->post($url, ['decision' => 'approve'])->assertSessionHasErrors('unscheduled_shift');
        $this->assertSame('rejected', $shift->refresh()->status);
    }
}
