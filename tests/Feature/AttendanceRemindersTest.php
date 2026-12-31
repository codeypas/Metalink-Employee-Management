<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $head;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(8, 0));
        $this->department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $this->employee = User::factory()->create(['department_id' => $this->department->id]);
    }

    private function shift(string $start, string $end): Shift
    {
        return Shift::query()->create([
            'user_id' => $this->employee->id,
            'department_id' => $this->department->id,
            'starts_at' => $start,
            'ends_at' => $end,
            'break_minutes' => 30,
            'is_published' => true,
        ]);
    }

    public function test_lateness_is_counted_from_the_scheduled_shift_start(): void
    {
        $this->shift('2027-03-01 15:00', '2027-03-01 20:00');
        $this->travelTo(now()->setTime(16, 30));

        $this->actingAs($this->employee)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();

        $this->assertSame(90, AttendanceDay::query()->sole()->late_minutes);
    }

    public function test_people_who_miss_the_start_of_their_shift_are_reminded_once(): void
    {
        $this->shift('2027-03-01 09:00', '2027-03-01 17:00');
        $this->travelTo(now()->setTime(9, 20));

        $this->artisan('attendance:remind')->assertSuccessful();
        $this->artisan('attendance:remind')->assertSuccessful();

        $this->assertSame('You forgot to clock in', $this->employee->notifications()->sole()->data['title']);
        $this->assertSame(1, $this->head->notifications()->count());
    }

    public function test_no_clock_in_reminder_when_they_already_clocked_in(): void
    {
        $this->shift('2027-03-01 09:00', '2027-03-01 17:00');
        $this->travelTo(now()->setTime(9, 5));
        $this->actingAs($this->employee)->post(route('attendance.clock-in'));
        $this->travelTo(now()->setTime(9, 30));

        $this->artisan('attendance:remind')->assertSuccessful();

        $this->assertSame(0, $this->employee->notifications()->count());
    }

    public function test_people_still_clocked_in_after_their_shift_are_reminded_to_clock_out(): void
    {
        $this->shift('2027-03-01 09:00', '2027-03-01 17:00');
        $this->travelTo(now()->setTime(9, 0));
        $this->actingAs($this->employee)->post(route('attendance.clock-in'));

        $this->travelTo(now()->setTime(17, 10));
        $this->artisan('attendance:remind')->assertSuccessful();
        $this->assertSame(0, $this->employee->notifications()->count());

        $this->travelTo(now()->setTime(17, 45));
        $this->artisan('attendance:remind')->assertSuccessful();
        $this->artisan('attendance:remind')->assertSuccessful();

        $this->assertSame('You forgot to clock out', $this->employee->notifications()->sole()->data['title']);
    }

    public function test_after_24_hours_they_are_clocked_out_at_their_scheduled_end(): void
    {
        $this->shift('2027-03-01 09:00', '2027-03-01 17:00');
        $this->travelTo(now()->setTime(9, 0));
        $this->actingAs($this->employee)->post(route('attendance.clock-in'));

        $this->travelTo(now()->setDate(2027, 3, 2)->setTime(8, 45));
        $this->artisan('attendance:auto-close')->assertSuccessful();
        $this->assertNull(AttendanceDay::query()->sole()->clock_out_at);

        $this->travelTo(now()->setTime(9, 15));
        $this->artisan('attendance:auto-close')->assertSuccessful();

        $day = AttendanceDay::query()->sole();
        $this->assertTrue($day->auto_closed);
        $this->assertSame('2027-03-01 17:00', $day->clock_out_at->format('Y-m-d H:i'));
        $this->assertSame(8 * 3600, $day->worked_seconds);
        $this->assertSame('You were clocked out automatically', $this->employee->notifications()->latest()->first()->data['title']);
    }

    public function test_clocking_in_closes_a_day_left_open(): void
    {
        $this->shift('2027-03-01 09:00', '2027-03-01 17:00');
        $this->travelTo(now()->setTime(9, 0));
        $this->actingAs($this->employee)->post(route('attendance.clock-in'));

        $this->travelTo(now()->setDate(2027, 3, 2)->setTime(8, 0));
        $this->actingAs($this->employee)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();

        $days = AttendanceDay::query()->orderBy('work_date')->get();
        $this->assertCount(2, $days);
        $this->assertSame('2027-03-01 17:00', $days[0]->clock_out_at->format('Y-m-d H:i'));
        $this->assertNull($days[1]->clock_out_at);
    }
}
