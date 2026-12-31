<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectUpdateTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2027, 3, 2)->setTime(17, 0));
        $department = Department::factory()->create();
        $this->owner = User::factory()->departmentHead()->create(['department_id' => $department->id]);
        $this->member = User::factory()->create(['department_id' => $department->id, 'name' => 'Ravi Thapa']);
        $this->project = Project::factory()->create(['department_id' => $department->id, 'owner_id' => $this->owner->id]);
        $this->project->members()->attach($this->member);
    }

    public function test_a_member_posts_what_they_did_today_and_moves_progress_and_status(): void
    {
        $this->actingAs($this->member)->post(route('projects.updates.store', $this->project), [
            'summary' => 'Built the invoice screen.', 'hours' => 6.5, 'progress' => 40, 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $update = ProjectUpdate::query()->sole();
        $this->assertSame('Built the invoice screen.', $update->summary);
        $this->assertSame(40, $this->project->fresh()->progress());
        $this->assertSame(1, $this->owner->notifications()->count());

        $this->actingAs($this->owner)->get(route('projects.show', $this->project))->assertSee('Built the invoice screen.')->assertSee('Reported by the team');
    }

    public function test_posting_again_the_same_day_edits_todays_entry(): void
    {
        $this->actingAs($this->member)->post(route('projects.updates.store', $this->project), ['summary' => 'Morning work.', 'progress' => 30]);
        $this->actingAs($this->member)->post(route('projects.updates.store', $this->project), ['summary' => 'Morning and afternoon work.', 'progress' => 45]);

        $this->assertSame('Morning and afternoon work.', ProjectUpdate::query()->sole()->summary);
        $this->assertSame(45, $this->project->fresh()->reported_progress);
    }

    public function test_the_next_day_starts_a_new_entry_and_yesterday_stays_as_written(): void
    {
        $this->actingAs($this->member)->post(route('projects.updates.store', $this->project), ['summary' => 'Day one.']);
        $this->travel(1)->days();
        $this->actingAs($this->member)->post(route('projects.updates.store', $this->project), ['summary' => 'Day two.']);

        $this->assertSame(['Day one.', 'Day two.'], ProjectUpdate::query()->orderBy('update_date')->pluck('summary')->all());
    }

    public function test_marking_the_project_completed_sets_progress_to_100(): void
    {
        $this->actingAs($this->member)->post(route('projects.updates.store', $this->project), ['summary' => 'Shipped.', 'status' => 'completed', 'progress' => 90]);

        $this->assertSame('completed', $this->project->fresh()->status);
        $this->assertSame(100, $this->project->fresh()->progress());
    }

    public function test_progress_follows_tasks_until_someone_reports_it(): void
    {
        Task::factory()->done()->create(['project_id' => $this->project->id, 'estimated_hours' => 1]);
        Task::factory()->create(['project_id' => $this->project->id, 'estimated_hours' => 3]);

        $this->assertSame(25, $this->project->load('tasks')->progress());
    }

    public function test_people_outside_the_project_cannot_post(): void
    {
        $outsider = User::factory()->create(['department_id' => Department::factory()->create()->id]);
        $colleague = User::factory()->create(['department_id' => $this->project->department_id]);

        $this->actingAs($outsider)->post(route('projects.updates.store', $this->project), ['summary' => 'Hi'])->assertForbidden();
        $this->actingAs($colleague)->post(route('projects.updates.store', $this->project), ['summary' => 'Hi'])->assertForbidden();
        $this->actingAs($colleague)->get(route('projects.show', $this->project))->assertOk()->assertDontSee('Post update');

        $this->assertSame(0, ProjectUpdate::query()->count());
    }

    public function test_a_blocker_alerts_the_owner(): void
    {
        $this->actingAs($this->member)->post(route('projects.updates.store', $this->project), ['summary' => 'Stuck.', 'blockers' => 'Waiting for API keys']);

        $this->assertStringStartsWith('Blocker on', $this->owner->notifications()->sole()->data['title']);
    }
}
