<?php

namespace Tests\Feature;

use App\Models\DailyReport;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_lead_assigns_a_task_and_the_assignee_is_notified(): void
    {
        $department = Department::factory()->create();
        $lead = User::factory()->teamLead()->create(['department_id' => $department->id]);
        $developer = User::factory()->create(['department_id' => $department->id]);

        $this->actingAs($lead)->post(route('tasks.store'), [
            'title' => 'Fix the login bug',
            'assignee_id' => $developer->id,
            'priority' => 'high',
            'due_date' => today()->addDay()->toDateString(),
        ])->assertSessionHasNoErrors();

        $task = Task::query()->sole();
        $this->assertSame($developer->id, $task->assignee_id);
        $this->assertSame(1, $developer->notifications()->count());
    }

    public function test_leads_cannot_assign_work_outside_their_department(): void
    {
        $lead = User::factory()->teamLead()->create(['department_id' => Department::factory()->create()->id]);
        $outsider = User::factory()->create(['department_id' => Department::factory()->create()->id]);

        $this->actingAs($lead)->post(route('tasks.store'), ['title' => 'Nope', 'assignee_id' => $outsider->id, 'priority' => 'low'])->assertForbidden();
    }

    public function test_finishing_a_task_records_completion_and_logged_hours(): void
    {
        $developer = User::factory()->create();
        $task = Task::factory()->create(['assignee_id' => $developer->id]);

        $this->actingAs($developer)->patch(route('tasks.status', $task), ['status' => 'done', 'hours' => 2.5])->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame('done', $task->status);
        $this->assertNotNull($task->completed_at);
        $this->assertEquals(2.5, $task->logged_hours);
    }

    public function test_blocking_a_task_requires_a_reason(): void
    {
        $developer = User::factory()->create();
        $task = Task::factory()->create(['assignee_id' => $developer->id]);

        $this->actingAs($developer)->patch(route('tasks.status', $task), ['status' => 'blocked'])->assertSessionHasErrors('blocked_reason');
    }

    public function test_colleagues_cannot_update_each_others_tasks(): void
    {
        $task = Task::factory()->create(['assignee_id' => User::factory()->create()->id]);

        $this->actingAs(User::factory()->create())->patch(route('tasks.status', $task), ['status' => 'done'])->assertForbidden();
    }

    public function test_project_progress_is_weighted_by_estimated_hours(): void
    {
        $project = Project::factory()->create();
        Task::factory()->done()->create(['project_id' => $project->id, 'estimated_hours' => 6]);
        Task::factory()->create(['project_id' => $project->id, 'estimated_hours' => 2]);

        $this->assertSame(75, $project->load('tasks')->progress());
    }

    public function test_a_daily_report_can_be_updated_the_same_day(): void
    {
        $developer = User::factory()->create();
        $this->actingAs($developer);

        $this->post(route('daily-reports.store'), ['completed' => 'First version'])->assertSessionHasNoErrors();
        $this->post(route('daily-reports.store'), ['completed' => 'Updated version'])->assertSessionHasNoErrors();

        $this->assertSame('Updated version', DailyReport::query()->sole()->completed);
    }
}
