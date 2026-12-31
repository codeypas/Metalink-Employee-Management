<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeScreenTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $head;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 3)->setTime(12, 0));
        $this->department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $this->employee = User::factory()->create(['department_id' => $this->department->id, 'name' => 'Ravi Thapa', 'hourly_rate' => 12.50]);
    }

    private function shift(string $start, string $end): Shift
    {
        return Shift::query()->create([
            'user_id' => $this->employee->id, 'department_id' => $this->department->id,
            'starts_at' => $start, 'ends_at' => $end, 'break_minutes' => 0, 'is_published' => true,
        ]);
    }

    public function test_employee_home_shows_the_month_and_this_weeks_pay(): void
    {
        $this->shift('2027-03-01 09:00', '2027-03-01 17:00');
        $this->shift('2027-03-04 09:00', '2027-03-04 17:00');
        AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => '2027-03-01', 'clock_in_at' => '2027-03-01 09:00', 'clock_out_at' => '2027-03-01 17:00', 'worked_seconds' => 8 * 3600]);

        $this->actingAs($this->employee)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<title>Home', false)
            ->assertSeeText("This week's pay")
            ->assertSee('£200.00')
            ->assertSee('£100.00')
            ->assertSee('8h 00m')
            ->assertDontSee('My performance');
    }

    public function test_pay_card_explains_a_missing_hourly_rate(): void
    {
        $this->employee->update(['hourly_rate' => 0]);

        $this->actingAs($this->employee)->get(route('dashboard'))->assertSeeText("Your hourly rate hasn't been set yet.");
    }

    public function test_employees_only_see_the_pages_they_need(): void
    {
        $this->actingAs($this->employee)->get(route('dashboard'))
            ->assertSee(route('schedule.index'))
            ->assertDontSee(route('people.index'))
            ->assertDontSee(route('departments.index'))
            ->assertDontSee(route('performance.index'))
            ->assertDontSee(route('assets.index'));

        $this->actingAs($this->head)->get(route('dashboard'))->assertSee(route('people.index'));
    }

    public function test_opening_the_notification_menu_marks_everything_read(): void
    {
        $this->employee->notify(new HrNotification('Hello', 'Body', route('schedule.index'), 'bell'));

        $this->actingAs($this->employee)->postJson(route('notifications.read'))->assertNoContent();

        $this->assertSame(0, $this->employee->unreadNotifications()->count());
    }

    public function test_opening_a_notification_marks_it_read_and_follows_internal_links_only(): void
    {
        $this->employee->notify(new HrNotification('Inside', 'Body', route('schedule.index'), 'bell'));
        $this->employee->notify(new HrNotification('Outside', 'Body', 'https://evil.example/phish', 'bell'));
        [$inside, $outside] = [$this->employee->notifications()->where('data->title', 'Inside')->sole(), $this->employee->notifications()->where('data->title', 'Outside')->sole()];

        $this->actingAs($this->employee)->get(route('notifications.open', $inside->id))->assertRedirect(route('schedule.index'));
        $this->actingAs($this->employee)->get(route('notifications.open', $outside->id))->assertRedirect(route('dashboard'));

        $this->assertSame(0, $this->employee->unreadNotifications()->count());
    }

    public function test_people_cannot_open_someone_elses_notification(): void
    {
        $this->head->notify(new HrNotification('Private', 'Body', '/', 'bell'));

        $this->actingAs($this->employee)->get(route('notifications.open', $this->head->notifications()->sole()->id))->assertNotFound();
    }

    public function test_managers_see_who_is_on_shift_and_when_they_started(): void
    {
        $this->shift('2027-03-03 09:00', '2027-03-03 17:00');
        AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => '2027-03-03', 'clock_in_at' => '2027-03-03 09:05']);

        $this->actingAs($this->head)->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('On shift now')
            ->assertSee('Started 9:05 AM')
            ->assertSee('In 9:05 AM')
            ->assertSee('End or edit');
    }

    public function test_employees_see_their_own_actual_start_time_on_the_schedule(): void
    {
        $this->shift('2027-03-03 09:00', '2027-03-03 17:00');
        AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => '2027-03-03', 'clock_in_at' => '2027-03-03 09:05']);

        $this->actingAs($this->employee)->get(route('schedule.index'))
            ->assertOk()
            ->assertSee('In 9:05 AM')
            ->assertDontSee('On shift now');
    }

    public function test_messages_is_a_button_at_the_bottom_right_and_not_in_the_side_menu(): void
    {
        foreach ([$this->employee, $this->head] as $user) {
            $html = $this->actingAs($user)->get(route('dashboard'))->assertSee('aria-label="Messages"', false)->getContent();
            $sideMenu = str($html)->between('<aside', '</aside>');

            $this->assertFalse($sideMenu->contains(route('messages.index')));
        }

        $this->get(route('messages.index'))->assertOk()->assertDontSee('aria-label="Messages"', false);
    }

    public function test_the_manage_attendance_button_gets_readable_data(): void
    {
        $this->actingAs($this->head)->get(route('dashboard'))
            ->assertSee("\$dispatch('manage-attendance', JSON.parse(", false)
            ->assertDontSee('&amp;quot;', false);
    }

    public function test_a_night_shift_started_yesterday_still_shows_as_working(): void
    {
        AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => '2027-03-02', 'clock_in_at' => '2027-03-02 22:00']);

        $this->actingAs($this->head)->get(route('dashboard'))->assertSee('Tue 10:00 PM');
    }
}
