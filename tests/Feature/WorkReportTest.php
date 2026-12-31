<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Services\LeaveService;
use App\Services\WorkReportService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkReportTest extends TestCase
{
    use RefreshDatabase;

    private User $head;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 31)->setTime(20, 0));
        $department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $department->id]);
        $this->employee = User::factory()->create(['department_id' => $department->id, 'name' => 'Ravi Thapa', 'employee_code' => 'MLV-1009', 'hourly_rate' => 12.71]);

        // The last day of the month must count: it used to be dropped from every date range.
        foreach (['2027-03-01', '2027-03-31'] as $date) {
            AttendanceDay::query()->create(['user_id' => $this->employee->id, 'work_date' => $date, 'clock_in_at' => "{$date} 09:00", 'clock_out_at' => "{$date} 17:00", 'break_seconds' => 3600, 'worked_seconds' => 7 * 3600]);
        }
        UnscheduledShift::factory()->approved()->create(['user_id' => $this->employee->id]);
        UnscheduledShift::factory()->create(['user_id' => $this->employee->id, 'started_at' => '2027-03-02 10:00', 'ended_at' => '2027-03-02 12:00']);
    }

    public function test_the_monthly_report_shows_hours_and_pay_in_numbers_and_words(): void
    {
        Setting::put('company_address', '1 High Street, London');

        // 7h + 7h + 2h at £12.71 = £88.97 + £88.97 + £25.42
        $this->actingAs($this->head)->get(route('people.work-report', $this->employee))
            ->assertOk()
            ->assertSee('Work report - Ravi Thapa - March 2027')
            ->assertSee(['1 High Street, London', 'MLV-1009', '01/03/2027', '31/03/2027', '09:00', '17:00', 'Unscheduled', '16h 00m', '£203.36'])
            ->assertSee('Two hundred and three pounds and thirty-six pence only')
            ->assertSee('1 unscheduled shift waiting for approval is not included.');
    }

    public function test_week_year_and_uk_tax_year_periods(): void
    {
        $page = fn (string $period, string $date) => $this->actingAs($this->head)->get(route('people.work-report', ['person' => $this->employee, 'period' => $period, 'date' => $date]))->assertOk();

        $page('week', '2027-03-31')->assertSee('29/03/2027 to 04/04/2027')->assertSee('£114.39');
        $page('year', '2027-03-31')->assertSee('01/01/2027 to 31/12/2027');
        $page('tax_year', '2027-04-05')->assertSee('06/04/2026 to 05/04/2027');
        $page('tax_year', '2027-04-06')->assertSee('06/04/2027 to 05/04/2028');
        $page('nonsense', 'nonsense')->assertSee('01/03/2027 to 31/03/2027');
    }

    public function test_only_the_persons_managers_can_open_the_report(): void
    {
        $outsider = User::factory()->departmentHead()->create(['department_id' => Department::factory()->create()->id]);

        $this->actingAs($this->employee)->get(route('people.work-report', $this->employee))->assertForbidden();
        $this->actingAs($outsider)->get(route('people.work-report', $this->employee))->assertForbidden();
        $this->actingAs($this->head)->get(route('people.show', $this->employee))->assertSee(route('people.work-report', $this->employee));
    }

    public function test_the_payroll_export_pays_the_same_amount_as_the_report(): void
    {
        $report = app(WorkReportService::class)->build($this->employee, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-31'));
        $csv = $this->actingAs($this->head)->get(route('timecards.export', ['from' => '2027-03-01', 'to' => '2027-03-31']))->streamedContent();

        $this->assertSame(203.36, $report['amount']);
        $this->assertStringContainsString('MLV-1009,"Ravi Thapa"', $csv);
        $this->assertStringContainsString(',2,16,2,', $csv);
        $this->assertStringContainsString(',12.71,203.36', $csv);
    }

    public function test_amounts_in_words(): void
    {
        $this->assertSame('Zero pounds only', Money::inWords(0));
        $this->assertSame('One pound and one penny only', Money::inWords(1.01));
        $this->assertSame('One thousand two hundred and forty-one pounds and fifty pence only', Money::inWords(1241.5));
    }

    public function test_a_bank_holiday_on_the_last_day_of_leave_is_not_charged(): void
    {
        Holiday::query()->create(['date' => '2027-05-03', 'name' => 'Early May bank holiday', 'is_optional' => false]);

        $this->assertSame(1.0, app(LeaveService::class)->workingDays('2027-04-30', '2027-05-03'));
    }

    public function test_company_details_can_be_saved(): void
    {
        $settings = ['company_name' => 'MetaLink Vision', 'company_number' => '01234567', 'company_address' => '', 'work_start' => '09:00', 'work_end' => '18:00', 'grace_minutes' => 10, 'break_allowance_minutes' => 60, 'break_warning_minutes' => 50, 'auto_clock_out' => '23:59', 'currency' => 'GBP'];

        $this->actingAs(User::factory()->superAdmin()->create())->put(route('settings.update'), $settings)->assertSessionHasNoErrors();

        $this->assertSame('01234567', Setting::get('company_number'));
    }
}
