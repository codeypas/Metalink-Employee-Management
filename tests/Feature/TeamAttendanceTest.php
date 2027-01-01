<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $head;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(11, 0));
        $this->department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $this->employee = User::factory()->create(['department_id' => $this->department->id, 'name' => 'Ravi Thapa']);
    }

    public function test_a_manager_starts_a_missed_shift_at_the_real_start_time(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.clock-in', $this->employee), ['time' => '09:05'])->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->where('user_id', $this->employee->id)->sole();
        $this->assertSame('09:05', $day->clock_in_at->format('H:i'));
        $this->assertFalse($day->is_late);
        $this->assertSame($this->head->id, $day->updated_by);
        $this->assertSame(1, $this->employee->notifications()->count());
    }

    public function test_a_manager_can_run_breaks_and_end_the_shift(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.clock-in', $this->employee), ['time' => '09:00']);
        $this->actingAs($this->head)->post(route('team-attendance.break.start', $this->employee))->assertSessionHasNoErrors();
        $this->travel(30)->minutes();
        $this->actingAs($this->head)->post(route('team-attendance.break.end', $this->employee))->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('team-attendance.clock-out', $this->employee), ['time' => '11:30'])->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->where('user_id', $this->employee->id)->sole();
        $this->assertSame('11:30', $day->clock_out_at->format('H:i'));
        $this->assertSame(1800, $day->break_seconds);
        $this->assertSame(2 * 3600, $day->worked_seconds);
    }

    public function test_the_super_admin_can_manage_anyones_attendance(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->post(route('team-attendance.clock-in', $this->head))->assertSessionHasNoErrors();

        $this->assertTrue(AttendanceDay::query()->where('user_id', $this->head->id)->sole()->isOpen());
    }

    public function test_times_in_the_future_are_refused(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.clock-in', $this->employee), ['time' => '13:00'])->assertSessionHasErrors('time');

        $this->assertSame(0, AttendanceDay::query()->count());
    }

    public function test_a_shift_cannot_end_before_it_started(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.clock-in', $this->employee), ['time' => '10:00']);

        $this->actingAs($this->head)->post(route('team-attendance.clock-out', $this->employee), ['time' => '09:30'])->assertSessionHasErrors('time');
    }

    public function test_managers_can_end_a_shift_left_open_in_the_last_seven_days(): void
    {
        AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => '2027-02-26', 'clock_in_at' => '2027-02-26 09:00']);

        $this->actingAs($this->head)->post(route('team-attendance.clock-out', $this->employee), ['time' => '17:30'])->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->sole();
        $this->assertSame('2027-02-26 17:30', $day->clock_out_at->format('Y-m-d H:i'));
        $this->assertSame((int) (8.5 * 3600), $day->worked_seconds);
    }

    public function test_shifts_older_than_seven_days_are_locked(): void
    {
        AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => '2027-02-22', 'clock_in_at' => '2027-02-22 09:00']);

        $this->actingAs($this->head)->post(route('team-attendance.clock-out', $this->employee))->assertSessionHasErrors('attendance');
        $this->actingAs($this->head)->post(route('team-attendance.edit', $this->employee), ['date' => '2027-02-22', 'clock_in' => '09:00', 'clock_out' => '17:00', 'break_minutes' => 30])->assertSessionHasErrors('date');

        $this->assertNull(AttendanceDay::query()->sole()->clock_out_at);
    }

    public function test_managers_can_edit_times_within_seven_days(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.edit', $this->employee), [
            'date' => '2027-02-23', 'clock_in' => '22:00', 'clock_out' => '06:00', 'break_minutes' => 60,
        ])->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->sole();
        $this->assertSame('2027-02-24 06:00', $day->clock_out_at->format('Y-m-d H:i'), 'An end before the start rolls over to the next day.');
        $this->assertSame(7 * 3600, $day->worked_seconds);
        $this->assertSame($this->head->id, $day->updated_by);
        $this->assertSame(1, $this->employee->notifications()->count());
    }

    public function test_edited_times_cannot_be_in_the_future(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.edit', $this->employee), [
            'date' => '2027-03-01', 'clock_in' => '09:00', 'clock_out' => '17:00', 'break_minutes' => 0,
        ])->assertSessionHasErrors('clock_in');

        $this->assertSame(0, AttendanceDay::query()->count());
    }

    public function test_corrections_older_than_seven_days_cannot_be_requested(): void
    {
        $this->actingAs($this->employee)->post(route('attendance.corrections.store'), [
            'work_date' => '2027-02-20', 'requested_clock_in' => '09:00', 'requested_clock_out' => '17:00', 'reason' => 'Forgot',
        ])->assertSessionHasErrors('work_date');
    }

    public function test_employees_and_managers_of_other_people_are_refused(): void
    {
        $colleague = User::factory()->create(['department_id' => $this->department->id]);
        $lead = User::factory()->teamLead()->create(['department_id' => $this->department->id]);

        $this->actingAs($colleague)->post(route('team-attendance.clock-in', $this->employee))->assertForbidden();
        $this->actingAs($lead)->post(route('team-attendance.clock-in', $this->head))->assertForbidden();
        $this->actingAs($this->head)->post(route('team-attendance.clock-in', $this->head))->assertForbidden();
    }

    public function test_a_manager_marks_a_no_show_and_it_clears_when_they_arrive(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.status', $this->employee), ['status' => 'no_show'])->assertSessionHasNoErrors();
        $this->actingAs($this->head)->get(route('dashboard'))->assertSee('No-show');

        $this->giveShift($this->employee, now()->subHour()->toDateTimeString(), now()->addHours(3)->toDateTimeString());
        $this->actingAs($this->employee)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();

        $this->assertNull(AttendanceDay::query()->sole()->status);
    }

    public function test_someone_who_clocked_in_cannot_be_a_no_show_but_can_go_home_sick(): void
    {
        $this->actingAs($this->head)->post(route('team-attendance.clock-in', $this->employee), ['time' => '09:00']);
        $this->actingAs($this->head)->post(route('team-attendance.status', $this->employee), ['status' => 'no_show'])->assertSessionHasErrors('status');

        $this->actingAs($this->head)->post(route('team-attendance.clock-out', $this->employee));
        $this->actingAs($this->head)->post(route('team-attendance.status', $this->employee), ['status' => 'sick'])->assertSessionHasNoErrors();

        $this->assertSame('Sick', AttendanceDay::query()->sole()->markedStatusLabel());
    }
}
