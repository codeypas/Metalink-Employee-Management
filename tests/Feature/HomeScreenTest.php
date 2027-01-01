<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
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

    public function test_the_back_button_is_only_on_pages_that_are_not_in_the_menu(): void
    {
        foreach ([$this->employee, $this->head] as $user) {
            $this->actingAs($user);

            foreach (['dashboard', 'attendance.index', 'schedule.index', 'leave.index', 'tasks.index', 'projects.index', 'documents.index', 'tickets.index'] as $menuPage) {
                $this->get(route($menuPage))->assertOk()->assertDontSee('aria-label="Back"', false);
            }

            foreach ([route('schedule.availability'), route('leave.create'), route('profile.edit'), route('people.show', $user)] as $secondPage) {
                $this->get($secondPage)->assertOk()->assertSee('<a href="'.route('dashboard').'" x-data="backButton(', false);
            }
        }

        foreach (['approvals.index', 'timecards.index', 'analytics.index', 'people.index', 'departments.index', 'performance.index'] as $managerPage) {
            $this->get(route($managerPage))->assertOk()->assertDontSee('aria-label="Back"', false);
        }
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

    public function test_every_home_page_shows_who_works_today_with_post_and_times(): void
    {
        $this->employee->update(['job_title' => 'Site Supervisor']);
        $this->shift('2027-03-03 13:15', '2027-03-03 21:45');
        $this->shift('2027-03-04 06:20', '2027-03-04 10:00');
        $this->shift('2027-03-03 05:05', '2027-03-03 06:06')->update(['is_published' => false]);
        $otherTeam = User::factory()->create(['department_id' => Department::factory()->create()->id]);

        foreach ([$this->employee, $this->head, $otherTeam] as $user) {
            $card = str($this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent())->after(e("Today's shifts"))->before('</ul>');

            $this->assertTrue($card->containsAll(['Ravi Thapa', 'Site Supervisor', '1:15 PM – 9:45 PM', 'Starts later']));
            $this->assertFalse($card->contains('6:20 AM') || $card->contains('5:05 AM'));
        }
    }

    public function test_managers_decide_time_off_on_home_and_on_approvals(): void
    {
        $type = LeaveType::factory()->create();
        $leave = LeaveRequest::query()->create(['user_id' => $this->employee->id, 'leave_type_id' => $type->id, 'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'days' => 1, 'status' => 'pending']);

        foreach (['dashboard', 'approvals.index'] as $page) {
            $this->actingAs($this->head)->get(route($page))->assertOk()->assertSee(route('approvals.leave', $leave), false);
        }

        $this->from(route('dashboard'))->post(route('approvals.leave', $leave), ['decision' => 'approve'])->assertRedirect(route('dashboard'));
        $this->assertSame('approved', $leave->fresh()->status);
        $this->get(route('dashboard'))->assertDontSee(route('approvals.leave', $leave), false)->assertSee('No time off or unscheduled shift requests waiting');
        $this->actingAs($this->employee)->get(route('dashboard'))->assertDontSee('to approve');
    }
}
