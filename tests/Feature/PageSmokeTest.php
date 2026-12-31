<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<string, User>
     */
    private array $team = [];

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $department = Department::query()->firstOrFail();

        foreach (Role::cases() as $role) {
            $this->team[$role->value] = User::factory()->role($role)->create(['department_id' => $department->id]);
        }

        $head = $this->team[Role::DepartmentHead->value];
        $employee = $this->team[Role::Employee->value];

        $this->project = Project::factory()->create(['department_id' => $department->id, 'owner_id' => $head->id]);
        $this->project->members()->attach($employee);
        Task::factory()->create(['project_id' => $this->project->id, 'assignee_id' => $employee->id, 'assigned_by' => $head->id]);
        Ticket::query()->create(['user_id' => $employee->id, 'subject' => 'Laptop charger', 'body' => 'Mine stopped working.']);
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function roles(): array
    {
        return collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->label() => [$role]])->all();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('MetaLink');
    }

    #[DataProvider('roles')]
    public function test_every_page_available_to_a_role_renders(Role $role): void
    {
        $user = $this->team[$role->value];
        $employee = $this->team[Role::Employee->value];
        $this->actingAs($user);

        $pages = [
            route('dashboard'), route('profile.edit'), route('attendance.index'), route('schedule.index'),
            route('schedule.index', ['week' => now()->addWeek()->toDateString()]), route('schedule.availability'),
            route('leave.index'), route('leave.create'), route('leave.calendar'), route('tasks.index'),
            route('projects.index'), route('projects.show', $this->project), route('daily-reports.index'),
            route('people.index'), route('people.show', $user), route('departments.index'),
            route('departments.show', $user->department_id), route('messages.index'), route('announcements.index'),
            route('performance.index'), route('performance.show', $user), route('documents.index'),
            route('onboarding.index'), route('assets.index'), route('expenses.index'), route('tickets.index'),
        ];

        if ($user->is($employee)) {
            array_push($pages, route('tasks.show', $employee->tasks()->firstOrFail()), route('tickets.show', Ticket::query()->firstOrFail()));
        }

        if ($user->isManager()) {
            array_push($pages, route('tasks.index', ['view' => 'team']), route('projects.create'), route('projects.edit', $this->project),
                route('approvals.index'), route('timecards.index'), route('analytics.index'),
                route('messages.index', ['channel' => 'department:'.$user->department_id]));
        }

        if ($user->isAdmin()) {
            array_push($pages, route('people.create'), route('people.edit', $employee), route('settings.index'), route('tickets.show', Ticket::query()->firstOrFail()));
        }

        foreach ($pages as $page) {
            $response = $this->get($page);
            $exception = $response->exception;
            $this->assertSame(200, $response->status(), $page.($exception ? ' → '.$exception->getMessage().' @ '.$exception->getFile().':'.$exception->getLine() : ''));
        }
    }

    public function test_bad_date_parameters_fall_back_instead_of_failing(): void
    {
        $this->actingAs($this->team[Role::SuperAdmin->value]);

        foreach ([route('attendance.index', ['month' => 'nonsense']), route('schedule.index', ['week' => '2026-99-99']),
            route('timecards.index', ['from' => '<script>', 'to' => '9999-01-01']), route('analytics.index', ['month' => '1-1'])] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_csv_exports_download(): void
    {
        $this->actingAs($this->team[Role::SuperAdmin->value]);

        $this->get(route('people.export'))->assertOk()->assertDownload();
        $this->get(route('timecards.export'))->assertOk()->assertDownload();
    }

    public function test_csv_exports_neutralise_spreadsheet_formulas(): void
    {
        $this->team[Role::Employee->value]->update(['name' => '=HYPERLINK("http://evil.test","x")']);
        $this->actingAs($this->team[Role::SuperAdmin->value]);

        $csv = $this->get(route('people.export'))->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_missing_pages_use_the_branded_error_page(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found');
    }
}
