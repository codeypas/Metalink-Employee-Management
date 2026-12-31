<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::factory()->create();
        $this->employee = User::factory()->create(['department_id' => $this->department->id, 'name' => 'Apollo Reader']);
    }

    /**
     * @return array<int, string>
     */
    private function titlesFor(User $user, string $term): array
    {
        return $this->actingAs($user)->getJson(route('search', ['q' => $term]))->assertOk()->json('results.*.title');
    }

    public function test_employees_find_only_their_own_work(): void
    {
        $elsewhere = Department::factory()->create();
        $colleague = User::factory()->create(['department_id' => $this->department->id, 'name' => 'Apollo Colleague']);
        Task::factory()->create(['title' => 'Apollo mine', 'assignee_id' => $this->employee->id]);
        Task::factory()->create(['title' => 'Apollo theirs', 'assignee_id' => $colleague->id]);
        Project::factory()->create(['name' => 'Apollo project', 'department_id' => $this->department->id]);
        Project::factory()->create(['name' => 'Apollo secret', 'department_id' => $elsewhere->id]);
        $file = ['category' => 'other', 'file_path' => 'x.pdf', 'original_name' => 'x.pdf', 'uploaded_by' => $colleague->id];
        Document::query()->create(['title' => 'Apollo policy', ...$file]);
        Document::query()->create(['title' => 'Apollo payslip', 'user_id' => $colleague->id, ...$file]);

        $this->assertEqualsCanonicalizing(['Apollo mine', 'Apollo project', 'Apollo policy'], $this->titlesFor($this->employee, 'apollo'));
    }

    public function test_managers_also_find_people_and_their_teams_tasks(): void
    {
        $head = User::factory()->departmentHead()->create(['department_id' => $this->department->id, 'name' => 'Head']);
        $outsider = User::factory()->create(['department_id' => Department::factory()->create()->id, 'name' => 'Outsider']);
        Task::factory()->create(['title' => 'Apollo team task', 'assignee_id' => $this->employee->id]);
        Task::factory()->create(['title' => 'Apollo other team', 'assignee_id' => $outsider->id]);

        $this->assertEqualsCanonicalizing(['Apollo Reader', 'Apollo team task'], $this->titlesFor($head, 'apollo'));
    }

    public function test_search_needs_two_letters_and_a_signed_in_user(): void
    {
        $this->getJson(route('search', ['q' => 'apollo']))->assertUnauthorized();
        $this->actingAs($this->employee)->getJson(route('search', ['q' => 'a']))->assertUnprocessable();
    }
}
