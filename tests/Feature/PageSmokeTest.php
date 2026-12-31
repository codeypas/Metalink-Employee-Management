<?php

namespace Tests\Feature;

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

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function demoAccounts(): array
    {
        return [
            'super admin' => ['admin@metalink.vision'],
            'hr admin' => ['hr@metalink.vision'],
            'department head' => ['head@metalink.vision'],
            'team lead' => ['lead@metalink.vision'],
            'employee' => ['employee@metalink.vision'],
        ];
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('MetaLink');
    }

    #[DataProvider('demoAccounts')]
    public function test_every_page_available_to_a_role_renders(string $email): void
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        $this->actingAs($user);

        $pages = [
            route('dashboard'), route('profile.edit'), route('attendance.index'), route('schedule.index'),
            route('schedule.index', ['week' => now()->addWeek()->toDateString()]), route('schedule.availability'),
            route('leave.index'), route('leave.create'), route('leave.calendar'), route('tasks.index'),
            route('projects.index'), route('daily-reports.index'), route('people.index'), route('people.show', $user),
            route('departments.index'), route('departments.show', Department::query()->first()), route('messages.index'),
            route('announcements.index'), route('performance.index'), route('performance.show', $user),
            route('documents.index'), route('onboarding.index'), route('assets.index'), route('expenses.index'),
            route('tickets.index'),
        ];

        $task = Task::query()->where('assignee_id', $user->id)->first();
        if ($task) {
            $pages[] = route('tasks.show', $task);
        }
        $project = Project::query()->first();
        $pages[] = route('projects.show', $project);
        $ticket = Ticket::query()->where('user_id', $user->id)->first();
        if ($ticket) {
            $pages[] = route('tickets.show', $ticket);
        }

        if ($user->isManager()) {
            array_push($pages, route('tasks.index', ['view' => 'team']), route('projects.create'), route('projects.edit', Project::query()->where('department_id', $user->department_id ?? $project->department_id)->first() ?? $project),
                route('approvals.index'), route('timecards.index'), route('analytics.index'), route('messages.index', ['channel' => 'department:'.($user->department_id ?? Department::query()->value('id'))]));
        }

        if ($user->isAdmin()) {
            array_push($pages, route('people.create'), route('people.edit', User::query()->where('email', 'employee@metalink.vision')->first()), route('settings.index'), route('tickets.show', Ticket::query()->first()));
        }

        foreach ($pages as $page) {
            $response = $this->get($page);
            $exception = $response->exception;
            $this->assertSame(200, $response->status(), $page.($exception ? ' → '.$exception->getMessage().' @ '.$exception->getFile().':'.$exception->getLine() : ''));
        }
    }

    public function test_csv_exports_download(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@metalink.vision')->firstOrFail());

        $this->get(route('people.export'))->assertOk()->assertDownload();
        $this->get(route('timecards.export'))->assertOk()->assertDownload();
    }
}
