<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $head;

    private User $employee;

    private LeaveType $annual;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday, 1 March 2027.
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(10, 0));

        $this->department = Department::factory()->create();
        $this->head = User::factory()->departmentHead()->create(['department_id' => $this->department->id]);
        $this->employee = User::factory()->create(['department_id' => $this->department->id, 'manager_id' => $this->head->id]);
        $this->annual = LeaveType::factory()->create(['name' => 'Annual leave', 'yearly_quota' => 5]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function requestLeave(string $start, string $end, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->employee)->post(route('leave.store'), [
            'leave_type_id' => $this->annual->id,
            'start_date' => $start,
            'end_date' => $end,
            ...$overrides,
        ]);
    }

    public function test_a_request_counts_working_days_and_notifies_the_approver(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-10')->assertSessionHasNoErrors();

        $request = LeaveRequest::query()->sole();
        $this->assertSame('pending', $request->status);
        $this->assertEquals(3, $request->days);
        $this->assertSame(1, $this->head->notifications()->count());
    }

    public function test_weekends_and_company_holidays_are_not_counted(): void
    {
        Holiday::query()->create(['name' => 'Spring holiday', 'date' => '2027-03-15']);

        // Friday to Tuesday: Fri, (Sat, Sun), (Mon holiday), Tue.
        $this->requestLeave('2027-03-12', '2027-03-16')->assertSessionHasNoErrors();

        $this->assertEquals(2, LeaveRequest::query()->sole()->days);
    }

    public function test_a_half_day_counts_as_half(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-08', ['half_day' => 'first_half'])->assertSessionHasNoErrors();

        $this->assertEquals(0.5, LeaveRequest::query()->sole()->days);
    }

    public function test_a_request_larger_than_the_balance_is_refused(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-15')->assertSessionHasErrors();

        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_pending_requests_count_against_the_balance(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-10')->assertSessionHasNoErrors();
        $this->requestLeave('2027-03-22', '2027-03-24')->assertSessionHasErrors();

        $this->assertSame(1, LeaveRequest::query()->count());
    }

    public function test_overlapping_requests_are_refused(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-09')->assertSessionHasNoErrors();
        $this->requestLeave('2027-03-09', '2027-03-09')->assertSessionHasErrors('start_date');
    }

    public function test_approving_uses_the_balance_and_notifies_the_employee(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-10');
        $request = LeaveRequest::query()->sole();

        $this->actingAs($this->head)->post(route('approvals.leave', $request), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->assertSame('approved', $request->fresh()->status);
        $balance = LeaveBalance::query()->where('user_id', $this->employee->id)->sole();
        $this->assertEquals(3, $balance->used);
        $this->assertEquals(2, $balance->remaining());
        $this->assertSame(1, $this->employee->notifications()->count());
    }

    public function test_a_request_cannot_be_decided_twice(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-10');
        $request = LeaveRequest::query()->sole();
        $this->actingAs($this->head)->post(route('approvals.leave', $request), ['decision' => 'approve']);

        $this->actingAs($this->head)->post(route('approvals.leave', $request), ['decision' => 'approve'])->assertSessionHasErrors('leave');

        $this->assertEquals(3, LeaveBalance::query()->where('user_id', $this->employee->id)->sole()->used);
    }

    public function test_a_manager_from_another_department_cannot_decide(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-10');
        $otherHead = User::factory()->departmentHead()->create(['department_id' => Department::factory()->create()->id]);

        $this->actingAs($otherHead)->post(route('approvals.leave', LeaveRequest::query()->sole()), ['decision' => 'approve'])->assertForbidden();
    }

    public function test_employees_cannot_open_the_approvals_inbox(): void
    {
        $this->actingAs($this->employee)->get(route('approvals.index'))->assertForbidden();
    }

    public function test_cancelling_approved_future_leave_refunds_the_balance(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-10');
        $request = LeaveRequest::query()->sole();
        $this->actingAs($this->head)->post(route('approvals.leave', $request), ['decision' => 'approve']);

        $this->actingAs($this->employee)->post(route('leave.cancel', $request))->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertEquals(0, LeaveBalance::query()->where('user_id', $this->employee->id)->sole()->used);
    }

    public function test_employees_cannot_cancel_someone_elses_request(): void
    {
        $this->requestLeave('2027-03-08', '2027-03-10');
        $colleague = User::factory()->create(['department_id' => $this->department->id]);

        $this->actingAs($colleague)->post(route('leave.cancel', LeaveRequest::query()->sole()))->assertForbidden();
    }

    public function test_unlimited_leave_types_do_not_need_a_balance(): void
    {
        $unpaid = LeaveType::factory()->unlimited()->create();

        $this->requestLeave('2027-03-08', '2027-03-19', ['leave_type_id' => $unpaid->id])->assertSessionHasNoErrors();
        $this->actingAs($this->head)->post(route('approvals.leave', LeaveRequest::query()->sole()), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->assertEquals(10, LeaveRequest::query()->sole()->days);
        $this->assertSame(0, LeaveBalance::query()->where('leave_type_id', $unpaid->id)->count());
    }
}
