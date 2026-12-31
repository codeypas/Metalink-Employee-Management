<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Admin pages must not get slower as the team grows: the number of queries stays flat (no N+1).
 */
class QueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function pages(): array
    {
        return [
            'home' => ['dashboard', 45],
            'schedule' => ['schedule.index', 25],
            'timecards' => ['timecards.index', 22],
            'approvals' => ['approvals.index', 18],
            'people' => ['people.index', 18],
            'analytics' => ['analytics.index', 40],
        ];
    }

    #[DataProvider('pages')]
    public function test_query_count_does_not_grow_with_the_team(string $route, int $budget): void
    {
        $this->seed();
        $admin = User::factory()->create(['role' => Role::SuperAdmin, 'department_id' => null]);

        $this->addStaff(3);
        $small = $this->queriesFor($admin, $route);
        $this->addStaff(30);
        $large = $this->queriesFor($admin, $route);

        $this->assertLessThanOrEqual($budget, $large, "{$route} ran {$large} queries.");
        $this->assertLessThanOrEqual($small + 1, $large, "{$route} went from {$small} to {$large} queries with 30 more staff: likely an N+1.");
    }

    private function addStaff(int $count): void
    {
        $department = Department::factory()->create();

        User::factory()->count($count)->create(['department_id' => $department->id])->each(function (User $user) use ($department) {
            AttendanceDay::query()->create(['user_id' => $user->id, 'work_date' => today(), 'clock_in_at' => now()->subHour()]);
            Shift::query()->create(['user_id' => $user->id, 'department_id' => $department->id, 'starts_at' => today()->setTime(9, 0), 'ends_at' => today()->setTime(17, 0), 'break_minutes' => 30, 'is_published' => true]);
        });
    }

    private function queriesFor(User $admin, string $route): int
    {
        $this->actingAs($admin)->get(route($route))->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get(route($route))->assertOk();

        return count(DB::getQueryLog());
    }
}
