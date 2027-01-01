<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Setting;
use App\Models\TimeCorrection;
use App\Models\User;
use App\Services\WorkReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_clocking_in_within_the_grace_period_is_on_time(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 8));
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 09:00', '2027-03-01 18:00');

        $this->actingAs($user)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->where('user_id', $user->id)->sole();
        $this->assertFalse($day->is_late);
        $this->assertSame(0, $day->late_minutes);
    }

    public function test_late_minutes_are_counted_from_the_start_of_the_working_day(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 25));
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 09:00', '2027-03-01 18:00');

        $this->actingAs($user)->post(route('attendance.clock-in'));

        $day = AttendanceDay::query()->where('user_id', $user->id)->sole();
        $this->assertTrue($day->is_late);
        $this->assertSame(25, $day->late_minutes);
    }

    public function test_an_employee_cannot_clock_in_twice_on_the_same_day(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 0));
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 09:00', '2027-03-01 18:00');

        $this->actingAs($user)->post(route('attendance.clock-in'));
        $this->actingAs($user)->post(route('attendance.clock-in'))->assertSessionHasErrors('attendance');

        $this->assertSame(1, AttendanceDay::query()->where('user_id', $user->id)->count());
    }

    public function test_a_full_day_with_a_break_records_worked_and_break_time(): void
    {
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 09:00', '2027-03-01 18:00');
        $this->actingAs($user);

        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 0));
        $this->post(route('attendance.clock-in'));
        $this->travelTo(now()->setTime(13, 0));
        $this->post(route('attendance.break.start'))->assertSessionHasNoErrors();
        $this->travelTo(now()->setTime(14, 10));
        $this->post(route('attendance.break.end'))->assertSessionHasNoErrors();
        $this->travelTo(now()->setTime(18, 0));
        $this->post(route('attendance.clock-out'))->assertRedirect(route('daily-reports.index'));

        $day = AttendanceDay::query()->where('user_id', $user->id)->sole();
        $this->assertSame(70 * 60, $day->break_seconds);
        $this->assertSame(9 * 3600 - 70 * 60, $day->worked_seconds);
        $this->assertSame(10 * 60, $day->breakOverrunSeconds());
    }

    public function test_starting_a_second_break_while_on_a_break_is_refused(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 0));
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 09:00', '2027-03-01 18:00');
        $this->actingAs($user)->post(route('attendance.clock-in'));
        $this->post(route('attendance.break.start'));

        $this->post(route('attendance.break.start'))->assertSessionHasErrors('attendance');
    }

    public function test_clocking_out_during_a_break_ends_the_break(): void
    {
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 09:00', '2027-03-01 18:00');
        $this->actingAs($user);
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 0));
        $this->post(route('attendance.clock-in'));
        $this->travelTo(now()->setTime(17, 30));
        $this->post(route('attendance.break.start'));
        $this->travelTo(now()->setTime(18, 0));

        $this->post(route('attendance.clock-out'))->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->with('breaks')->where('user_id', $user->id)->sole();
        $this->assertNotNull($day->breaks->sole()->ended_at);
        $this->assertSame(30 * 60, $day->break_seconds);
    }

    public function test_forgotten_clock_outs_are_closed_automatically(): void
    {
        $user = User::factory()->create();
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 0));
        AttendanceDay::query()->create(['user_id' => $user->id, 'work_date' => today(), 'clock_in_at' => now()]);

        $this->travelTo(now()->setDate(2027, 3, 2)->setTime(9, 30));
        $this->artisan('attendance:auto-close')->assertSuccessful();

        $day = AttendanceDay::query()->where('user_id', $user->id)->sole();
        $this->assertTrue($day->auto_closed);
        $this->assertSame('2027-03-01 18:00:00', $day->clock_out_at->format('Y-m-d H:i:s'), 'No shift, so the normal end of day is used.');
    }

    public function test_office_clock_in_can_be_restricted_to_office_ip_addresses(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 0));
        Setting::put('restrict_clock_in_ips', '10.0.0.1');
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 09:00', '2027-03-01 18:00');

        $this->actingAs($user)->post(route('attendance.clock-in'), ['work_mode' => 'office'])->assertSessionHasErrors('attendance');
        $this->actingAs($user)->post(route('attendance.clock-in'), ['work_mode' => 'remote'])->assertSessionHasNoErrors();
    }

    public function test_employees_can_request_a_timecard_correction_and_managers_apply_it(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 30));
        $department = Department::factory()->create();
        $head = User::factory()->departmentHead()->create(['department_id' => $department->id]);
        $employee = User::factory()->create(['department_id' => $department->id]);
        $this->giveShift($employee, '2027-03-01 09:00', '2027-03-01 18:00');
        $this->actingAs($employee)->post(route('attendance.clock-in'));
        $this->travelTo(now()->setTime(17, 0));
        $this->post(route('attendance.clock-out'));

        $this->post(route('attendance.corrections.store'), [
            'work_date' => '2027-03-01',
            'requested_clock_in' => '09:00',
            'requested_clock_out' => '18:00',
            'reason' => 'Badge reader was down.',
        ])->assertSessionHasNoErrors();

        $correction = TimeCorrection::query()->sole();
        $this->actingAs($head)->post(route('approvals.correction', $correction), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->where('user_id', $employee->id)->sole();
        $this->assertSame('09:00', $day->clock_in_at->format('H:i'));
        $this->assertSame('18:00', $day->clock_out_at->format('H:i'));
        $this->assertFalse($day->is_late);
        $this->assertSame(9 * 3600, $day->worked_seconds);
    }

    public function test_clock_in_opens_59_minutes_before_the_shift_and_the_early_time_is_paid(): void
    {
        $user = User::factory()->create(['hourly_rate' => 12]);
        $this->giveShift($user, '2027-03-01 10:00', '2027-03-01 18:00');
        $this->actingAs($user);

        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(9, 0));
        $this->get(route('dashboard'))->assertSee('9:01 AM')->assertSee('Start unscheduled shift')->assertDontSee('action="'.route('attendance.clock-in').'"', false);
        $this->post(route('attendance.clock-in'))->assertSessionHasErrors(['attendance' => 'You can clock in from 9:01 AM for your 10:00 AM shift.']);

        $this->travelTo(now()->setTime(9, 1));
        $this->get(route('dashboard'))->assertSee('action="'.route('attendance.clock-in').'"', false)->assertDontSee('Start unscheduled shift');
        $this->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
        $this->travelTo(now()->setTime(18, 1));
        $this->post(route('attendance.clock-out'))->assertSessionHasNoErrors();

        $day = AttendanceDay::query()->sole();
        $this->assertFalse($day->is_late);
        $this->assertSame(9 * 3600, $day->worked_seconds);
        $this->assertEquals(108, app(WorkReportService::class)->build($user, CarbonImmutable::today(), CarbonImmutable::today())['amount']);
    }

    public function test_without_a_shift_only_an_unscheduled_shift_can_be_started(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(12, 0));
        $user = User::factory()->create();
        $this->giveShift($user, '2027-03-01 06:00', '2027-03-01 11:00');
        $this->giveShift($user, '2027-03-01 11:00', '2027-03-01 18:00')->update(['is_published' => false]);

        foreach (['dashboard', 'attendance.index'] as $page) {
            $this->actingAs($user)->get(route($page))->assertOk()->assertSee('Start unscheduled shift')->assertDontSee('action="'.route('attendance.clock-in').'"', false)->assertDontSee('aria-label="Clock in"', false);
        }

        $this->post(route('attendance.clock-in'))->assertSessionHasErrors('attendance');
        $this->assertSame(0, AttendanceDay::query()->count());
    }

    public function test_clocking_in_before_midnight_counts_for_the_shift_after_midnight(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->giveShift($user, '2027-03-02 00:30', '2027-03-02 08:00');
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(23, 40));
        AttendanceDay::query()->create(['user_id' => $user->id, 'work_date' => '2027-03-01', 'clock_in_at' => '2027-03-01 09:00', 'clock_out_at' => '2027-03-01 17:00', 'worked_seconds' => 8 * 3600]);

        $this->post(route('attendance.clock-in'))->assertSessionHasNoErrors();

        $night = AttendanceDay::query()->latest('id')->first();
        $this->assertSame('2027-03-02', $night->work_date->toDateString());
        $this->assertFalse($night->is_late);
        $this->get(route('dashboard'))->assertOk()->assertSee('Clocked in at 11:40 PM');
    }

    public function test_the_super_admin_can_always_clock_in(): void
    {
        $admin = User::factory()->create(['role' => Role::SuperAdmin]);

        $this->actingAs($admin)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
    }
}
