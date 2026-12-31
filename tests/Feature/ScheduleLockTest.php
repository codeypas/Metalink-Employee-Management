<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleLockTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 3 March 2027: Monday and Tuesday of this week are already in the past.
        $this->travelTo(now()->setDate(2027, 3, 3)->setTime(10, 0));
        $this->department = Department::factory()->create();
        $this->admin = User::factory()->superAdmin()->create();
        $this->employee = User::factory()->create(['department_id' => $this->department->id]);
    }

    public function test_shifts_can_be_added_for_today_and_upcoming_days(): void
    {
        foreach (['2027-03-03', '2027-03-04', '2027-03-15'] as $date) {
            $this->actingAs($this->admin)->post(route('schedule.store'), $this->shift($date))->assertSessionHasNoErrors();
        }

        $this->assertSame(3, Shift::query()->count());
    }

    public function test_no_one_can_add_a_shift_to_a_past_day(): void
    {
        $this->actingAs($this->admin)->post(route('schedule.store'), $this->shift('2027-03-02'))->assertSessionHasErrors('date');
        $this->actingAs($this->admin)->post(route('schedule.store'), $this->shift('2027-02-24'))->assertSessionHasErrors('date');

        $this->assertSame(0, Shift::query()->count());
    }

    public function test_past_shifts_cannot_be_changed_moved_or_removed(): void
    {
        $past = $this->existingShift('2027-03-01 09:00', '2027-03-01 17:00');

        $this->actingAs($this->admin)->put(route('schedule.update', $past), $this->shift('2027-03-05'))->assertSessionHasErrors('shift');
        $this->actingAs($this->admin)->delete(route('schedule.destroy', $past))->assertSessionHasErrors('shift');

        $this->assertTrue($past->fresh()->starts_at->isSameDay('2027-03-01'));
    }

    public function test_an_upcoming_shift_cannot_be_moved_into_the_past(): void
    {
        $upcoming = $this->existingShift('2027-03-05 09:00', '2027-03-05 17:00');

        $this->actingAs($this->admin)->put(route('schedule.update', $upcoming), $this->shift('2027-03-02'))->assertSessionHasErrors('date');

        $this->assertTrue($upcoming->fresh()->starts_at->isSameDay('2027-03-05'));
    }

    public function test_copying_into_a_past_week_is_refused(): void
    {
        $this->existingShift('2027-02-15 09:00', '2027-02-15 17:00');

        $this->actingAs($this->admin)->post(route('schedule.copy'), ['week' => '2027-02-22'])->assertSessionHasErrors('shift');

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_copying_last_week_skips_days_that_have_passed_and_existing_shifts(): void
    {
        $this->existingShift('2027-02-22 09:00', '2027-02-22 17:00');
        $this->existingShift('2027-02-25 09:00', '2027-02-25 17:00');
        $this->existingShift('2027-02-26 09:00', '2027-02-26 17:00');
        $this->existingShift('2027-03-05 09:00', '2027-03-05 17:00');

        $this->actingAs($this->admin)->post(route('schedule.copy'), ['week' => '2027-03-01'])->assertSessionHasNoErrors();

        $copied = Shift::query()->whereBetween('starts_at', ['2027-03-01', '2027-03-07 23:59'])->orderBy('starts_at')->pluck('starts_at')->map->toDateString()->all();
        $this->assertSame(['2027-03-04', '2027-03-05'], $copied);
    }

    public function test_publishing_leaves_past_drafts_alone(): void
    {
        $past = $this->existingShift('2027-03-01 09:00', '2027-03-01 17:00');
        $upcoming = $this->existingShift('2027-03-04 09:00', '2027-03-04 17:00');

        $this->actingAs($this->admin)->post(route('schedule.publish'), ['week' => '2027-03-01'])->assertSessionHasNoErrors();

        $this->assertFalse($past->fresh()->is_published);
        $this->assertTrue($upcoming->fresh()->is_published);
    }

    public function test_the_schedule_shows_past_weeks_as_read_only(): void
    {
        $this->actingAs($this->admin)->get(route('schedule.index', ['week' => '2027-02-22']))->assertOk()->assertSee('Past week, read only')->assertDontSee('Copy last week');
        $this->actingAs($this->admin)->get(route('schedule.index', ['week' => '2027-03-08']))->assertOk()->assertSee('Copy last week');
    }

    /**
     * @return array<string, mixed>
     */
    private function shift(string $date): array
    {
        return ['user_id' => $this->employee->id, 'date' => $date, 'start_time' => '09:00', 'end_time' => '17:00', 'break_minutes' => 60];
    }

    private function existingShift(string $startsAt, string $endsAt): Shift
    {
        return Shift::query()->create([
            'user_id' => $this->employee->id, 'department_id' => $this->department->id,
            'starts_at' => $startsAt, 'ends_at' => $endsAt, 'break_minutes' => 60, 'is_published' => false,
        ]);
    }
}
