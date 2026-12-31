<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Asset;
use App\Models\AttendanceDay;
use App\Models\DailyReport;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Holiday;
use App\Models\Kudo;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Message;
use App\Models\OnboardingItem;
use App\Models\PerformanceReview;
use App\Models\Project;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TimeCorrection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Seeds a realistic demo company so every screen has something to show.
 */
class DemoSeeder extends Seeder
{
    /**
     * People who should start today without a clock-in, so the demo logins can try it.
     *
     * @var list<string>
     */
    private const FRESH_TODAY = ['admin@metalink.vision', 'employee@metalink.vision', 'lead@metalink.vision'];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        mt_srand(2027);
        fake()->seed(2027);
        EloquentModel::unguard();

        $departments = Department::query()->get()->keyBy('name');
        $people = $this->seedPeople($departments);
        $working = $people->where('status', 'active');

        $this->seedLeave($working);
        $this->seedAttendance($working);
        $this->seedShifts($working, $departments);
        $this->seedProjectsAndTasks($working, $departments);
        $this->seedDailyReports($working);
        $this->seedEngagement($working, $departments);
        $this->seedServices($working);

        EloquentModel::reguard();
    }

    /**
     * @param  Collection<string, Department>  $departments
     * @return Collection<int, User>
     */
    private function seedPeople(Collection $departments): Collection
    {
        $staff = [
            // [name, email, role, department, title, hourly rate]
            ['Aarav Sharma', 'admin@metalink.vision', Role::SuperAdmin, null, 'Managing Director', 60],
            ['Priya Gurung', 'hr@metalink.vision', Role::HrAdmin, null, 'HR Manager', 38],
            ['Daniel Okafor', 'head@metalink.vision', Role::DepartmentHead, 'Development', 'Head of Engineering', 52],
            ['Sofia Martins', 'lead@metalink.vision', Role::TeamLead, 'Development', 'Lead Developer', 44],
            ['Ravi Thapa', 'employee@metalink.vision', Role::Employee, 'Development', 'Full-stack Developer', 32],
            ['Mei Lin', 'mei.lin@metalink.vision', Role::Employee, 'Development', 'Frontend Developer', 30],
            ['Lucas Becker', 'lucas.becker@metalink.vision', Role::Employee, 'Development', 'Backend Developer', 31],
            ['Anita Rai', 'anita.rai@metalink.vision', Role::Employee, 'Development', 'QA Engineer', 27],
            ['Omar Haddad', 'omar.haddad@metalink.vision', Role::DepartmentHead, 'Implementation', 'Implementation Manager', 45],
            ['Grace Kim', 'grace.kim@metalink.vision', Role::Employee, 'Implementation', 'Implementation Consultant', 29],
            ['Bikash Magar', 'bikash.magar@metalink.vision', Role::Employee, 'Implementation', 'Data Migration Specialist', 28],
            ['Elena Petrova', 'elena.petrova@metalink.vision', Role::Employee, 'Implementation', 'Client Trainer', 26],
            ['James Carter', 'james.carter@metalink.vision', Role::DepartmentHead, 'Sales', 'Head of Sales', 48],
            ['Sita Karki', 'sita.karki@metalink.vision', Role::TeamLead, 'Sales', 'Sales Team Lead', 36],
            ['Noah Williams', 'noah.williams@metalink.vision', Role::Employee, 'Sales', 'Account Executive', 27],
            ['Fatima Zahra', 'fatima.zahra@metalink.vision', Role::Employee, 'Sales', 'Business Development Rep', 24],
            ['Chloe Dubois', 'chloe.dubois@metalink.vision', Role::DepartmentHead, 'Marketing', 'Marketing Manager', 42],
            ['Arjun Patel', 'arjun.patel@metalink.vision', Role::Employee, 'Marketing', 'Content Strategist', 26],
            ['Hana Sato', 'hana.sato@metalink.vision', Role::Employee, 'Marketing', 'Graphic Designer', 27],
            ['Mateo Rossi', 'mateo.rossi@metalink.vision', Role::DepartmentHead, 'R&D', 'R&D Lead', 50],
            ['Kavya Iyer', 'kavya.iyer@metalink.vision', Role::Employee, 'R&D', 'Research Engineer', 35],
            ['Samir Shrestha', 'samir.shrestha@metalink.vision', Role::Employee, 'R&D', 'Machine Learning Engineer', 38],
            ['Zoe Taylor', 'zoe.taylor@metalink.vision', Role::Employee, 'Sales', 'Sales Associate', 22],
            ['Leo Novak', 'leo.novak@metalink.vision', Role::Employee, 'Development', 'Junior Developer', 21],
        ];

        $code = 1000;
        $people = collect($staff)->map(function (array $row) use ($departments, &$code) {
            [$name, $email, $role, $department, $title, $rate] = $row;
            $code++;

            return User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => 'password',
                'role' => $role,
                'department_id' => $department ? $departments[$department]->id : null,
                'job_title' => $title,
                'employee_code' => "MLV-{$code}",
                'hourly_rate' => $rate,
                'contract_hours' => 40,
                'employment_type' => $title === 'Sales Associate' ? 'part_time' : 'full_time',
                'phone' => fake()->numerify('+1 555 ### ####'),
                'join_date' => $email === 'leo.novak@metalink.vision' ? today()->subDays(9) : fake()->dateTimeBetween('-4 years', '-4 months'),
                'birth_date' => fake()->dateTimeBetween('-45 years', '-22 years'),
                'status' => 'active',
                'emergency_contact' => fake()->name().', '.fake()->numerify('+1 555 ### ####'),
                'email_verified_at' => now(),
            ]);
        });

        foreach ($departments as $department) {
            $head = $people->first(fn (User $user) => $user->department_id === $department->id && $user->role === Role::DepartmentHead);
            $department->update(['head_user_id' => $head?->id]);
        }

        $admin = $people->firstWhere('email', 'admin@metalink.vision');
        $people->each(function (User $user) use ($people, $admin) {
            $manager = match ($user->role) {
                Role::SuperAdmin => null,
                Role::HrAdmin, Role::DepartmentHead => $admin,
                Role::TeamLead => $people->first(fn (User $other) => $other->department_id === $user->department_id && $other->role === Role::DepartmentHead),
                Role::Employee => $people->first(fn (User $other) => $other->department_id === $user->department_id && $other->role === Role::TeamLead)
                    ?? $people->first(fn (User $other) => $other->department_id === $user->department_id && $other->role === Role::DepartmentHead),
            };
            $user->update(['manager_id' => $manager?->id]);
        });

        User::factory()->inactive()->create([
            'name' => 'Tom Fischer',
            'email' => 'tom.fischer@metalink.vision',
            'department_id' => $departments['Marketing']->id,
            'job_title' => 'Former Marketing Assistant',
            'employee_code' => 'MLV-0999',
        ]);

        return $people;
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private function seedLeave(Collection $people): void
    {
        $types = LeaveType::query()->get()->keyBy('code');
        $year = now()->year;

        foreach ($people as $user) {
            foreach ($types->filter->isLimited() as $type) {
                LeaveBalance::query()->firstOrCreate(
                    ['user_id' => $user->id, 'leave_type_id' => $type->id, 'year' => $year],
                    ['allocated' => $type->yearly_quota, 'used' => 0],
                );
            }
        }

        $requests = [
            // [email, type, start offset (working days from today), length, status, reason]
            ['mei.lin@metalink.vision', 'AL', -12, 3, 'approved', 'Family trip'],
            ['grace.kim@metalink.vision', 'SL', -6, 1, 'approved', 'Flu'],
            ['noah.williams@metalink.vision', 'CL', -3, 1, 'approved', 'Personal errand'],
            ['hana.sato@metalink.vision', 'AL', 0, 2, 'approved', 'Year-end break'],
            ['lucas.becker@metalink.vision', 'AL', 4, 5, 'pending', 'Visiting family abroad'],
            ['employee@metalink.vision', 'CL', 6, 1, 'pending', 'Moving house'],
            ['fatima.zahra@metalink.vision', 'AL', 8, 2, 'pending', 'Wedding of a friend'],
            ['kavya.iyer@metalink.vision', 'SL', -20, 2, 'approved', 'Medical appointment'],
            ['arjun.patel@metalink.vision', 'AL', 10, 3, 'rejected', 'Holiday'],
        ];

        foreach ($requests as [$email, $code, $offset, $length, $status, $reason]) {
            $user = $people->firstWhere('email', $email);
            $start = $this->shiftWorkingDays(CarbonImmutable::today(), $offset);
            $end = $this->shiftWorkingDays($start, $length - 1);
            $approver = $user->approvers()->first();

            LeaveRequest::query()->create([
                'user_id' => $user->id,
                'leave_type_id' => $types[$code]->id,
                'start_date' => $start,
                'end_date' => $end,
                'days' => $length,
                'reason' => $reason,
                'status' => $status,
                'approver_id' => $status === 'pending' ? null : $approver?->id,
                'decided_at' => $status === 'pending' ? null : $start->subDays(5),
                'decision_note' => $status === 'rejected' ? 'Overlaps the client launch, can we move it a week?' : null,
            ]);

            if ($status === 'approved' && $types[$code]->isLimited() && $start->year === now()->year) {
                LeaveBalance::query()->where(['user_id' => $user->id, 'leave_type_id' => $types[$code]->id, 'year' => $start->year])->increment('used', $length);
            }
        }
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private function seedAttendance(Collection $people): void
    {
        $weekend = [0, 6];
        $holidays = Holiday::query()->where('is_optional', false)->pluck('date')->map->toDateString()->all();
        $onLeave = LeaveRequest::query()->where('status', 'approved')->get();
        $start = CarbonImmutable::today()->subDays(45);

        foreach ($people as $user) {
            $reliability = mt_rand(70, 100) / 100;

            for ($date = $start; $date->lt(CarbonImmutable::today()); $date = $date->addDay()) {
                if (in_array($date->dayOfWeek, $weekend, true) || in_array($date->toDateString(), $holidays, true)) {
                    continue;
                }
                if ($onLeave->contains(fn (LeaveRequest $leave) => $leave->user_id === $user->id && $date->betweenIncluded($leave->start_date, $leave->end_date))) {
                    continue;
                }
                if (mt_rand(1, 100) > 96) {
                    continue;
                }

                $lateChance = (1 - $reliability) * 100;
                $clockIn = $date->setTime(8, 40)->addMinutes(mt_rand(0, 25) + (mt_rand(1, 100) <= $lateChance ? mt_rand(15, 50) : 0));
                $breakStart = $date->setTime(12, 45)->addMinutes(mt_rand(0, 45));
                $breakMinutes = mt_rand(1, 100) <= $lateChance / 2 ? mt_rand(62, 85) : mt_rand(35, 60);
                $clockOut = $date->setTime(17, 45)->addMinutes(mt_rand(0, 60));
                $minutesAfterStart = (int) $date->setTime(9, 0)->diffInMinutes($clockIn, false);
                $lateMinutes = $minutesAfterStart > 10 ? $minutesAfterStart : 0;
                $autoClosed = mt_rand(1, 100) === 1;

                $day = AttendanceDay::query()->create([
                    'user_id' => $user->id,
                    'work_date' => $date->toDateString(),
                    'clock_in_at' => $clockIn,
                    'clock_out_at' => $autoClosed ? $date->setTime(23, 59) : $clockOut,
                    'break_seconds' => $breakMinutes * 60,
                    'worked_seconds' => (int) $clockIn->diffInSeconds($autoClosed ? $date->setTime(23, 59) : $clockOut) - $breakMinutes * 60,
                    'is_late' => $lateMinutes > 0,
                    'late_minutes' => $lateMinutes,
                    'auto_closed' => $autoClosed,
                    'work_mode' => mt_rand(1, 100) <= 20 ? 'remote' : 'office',
                    'approval_status' => $date->lt(CarbonImmutable::today()->subDays(7)) ? 'approved' : 'pending',
                    'approved_at' => $date->lt(CarbonImmutable::today()->subDays(7)) ? $date->addDays(2) : null,
                    'approved_by' => $date->lt(CarbonImmutable::today()->subDays(7)) ? $user->manager_id : null,
                ]);
                $day->breaks()->create(['started_at' => $breakStart, 'ended_at' => $breakStart->addMinutes($breakMinutes), 'type' => 'lunch']);
            }

            $this->seedToday($user);
        }

        $ravi = $people->firstWhere('email', 'employee@metalink.vision');
        $lastDay = AttendanceDay::query()->where('user_id', $ravi->id)->latest('work_date')->first();
        if ($lastDay) {
            TimeCorrection::query()->create([
                'user_id' => $ravi->id,
                'attendance_day_id' => $lastDay->id,
                'work_date' => $lastDay->work_date,
                'requested_clock_in' => '08:55',
                'requested_clock_out' => '18:30',
                'reason' => 'Forgot to clock out after the release call, I stayed until 6:30 PM.',
            ]);
        }
    }

    /**
     * Puts most of the team on the clock today, a few of them on a break.
     */
    private function seedToday(User $user): void
    {
        $now = CarbonImmutable::now();
        if (in_array($user->email, self::FRESH_TODAY, true) || $now->isWeekend() || $now->hour < 9 || mt_rand(1, 100) > 85) {
            return;
        }

        $clockIn = $now->setTime(8, 40)->addMinutes(mt_rand(0, 40));
        $minutesAfterStart = (int) $now->setTime(9, 0)->diffInMinutes($clockIn, false);
        $lateMinutes = $minutesAfterStart > 10 ? $minutesAfterStart : 0;
        $day = AttendanceDay::query()->create([
            'user_id' => $user->id,
            'work_date' => $now->toDateString(),
            'clock_in_at' => $clockIn,
            'is_late' => $lateMinutes > 0,
            'late_minutes' => $lateMinutes,
            'work_mode' => mt_rand(1, 100) <= 25 ? 'remote' : 'office',
        ]);

        if ($now->hour >= 13 && mt_rand(1, 100) <= 70) {
            $breakStart = $now->setTime(12, 50)->addMinutes(mt_rand(0, 20));
            $day->breaks()->create(['started_at' => $breakStart, 'ended_at' => $breakStart->addMinutes(mt_rand(40, 55)), 'type' => 'lunch']);
            $day->update(['break_seconds' => (int) $day->breaks()->first()->started_at->diffInSeconds($day->breaks()->first()->ended_at)]);
        } elseif ($now->hour >= 11 && mt_rand(1, 100) <= 20) {
            $day->breaks()->create(['started_at' => $now->subMinutes(mt_rand(5, 25)), 'type' => 'break']);
        }
    }

    /**
     * @param  Collection<int, User>  $people
     * @param  Collection<string, Department>  $departments
     */
    private function seedShifts(Collection $people, Collection $departments): void
    {
        $creator = $people->firstWhere('email', 'hr@metalink.vision');
        $weekStart = CarbonImmutable::now()->startOfWeek();
        $positions = ['Development' => 'Engineering', 'Implementation' => 'Client site', 'Sales' => 'Sales floor', 'Marketing' => 'Studio', 'R&D' => 'Lab'];

        foreach ([0, 1] as $week) {
            foreach ($people->whereNotNull('department_id') as $user) {
                $department = $departments->firstWhere('id', $user->department_id);
                $days = $user->employment_type === 'part_time' ? [1, 3, 5] : [1, 2, 3, 4, 5];

                foreach ($days as $weekday) {
                    $date = $weekStart->addWeeks($week)->addDays($weekday - 1);
                    $early = $department->name === 'Sales' && $user->id % 2 === 0;

                    Shift::query()->create([
                        'user_id' => $user->id,
                        'department_id' => $user->department_id,
                        'created_by' => $creator->id,
                        'starts_at' => $date->setTime($early ? 8 : 9, 0),
                        'ends_at' => $date->setTime($early ? 17 : 18, 0),
                        'break_minutes' => 60,
                        'position' => $positions[$department->name] ?? null,
                        'location' => $department->name === 'Implementation' && $weekday === 3 ? 'Client office' : 'Head office',
                        'is_published' => $week === 0,
                    ]);
                }
            }
        }

        foreach ([['Sales', 6, 10, 15], ['Implementation', 2, 13, 18], ['Development', 6, 10, 14]] as [$name, $weekday, $from, $to]) {
            $date = $weekStart->addWeek()->addDays($weekday - 1);
            Shift::query()->create([
                'department_id' => $departments[$name]->id,
                'created_by' => $creator->id,
                'starts_at' => $date->setTime($from, 0),
                'ends_at' => $date->setTime($to, 0),
                'break_minutes' => 30,
                'position' => $name === 'Development' ? 'On-call support' : 'Extra cover',
                'location' => 'Head office',
                'notes' => 'Open shift: claim it from your schedule.',
                'is_published' => true,
            ]);
        }

        $noah = $people->firstWhere('email', 'noah.williams@metalink.vision');
        $zoe = $people->firstWhere('email', 'zoe.taylor@metalink.vision');
        $shift = Shift::query()->where('user_id', $noah->id)->where('starts_at', '>', now())->orderBy('starts_at')->first();
        if ($shift) {
            ShiftSwap::query()->create(['shift_id' => $shift->id, 'requester_id' => $noah->id, 'target_user_id' => $zoe->id, 'type' => 'swap', 'reason' => 'Dentist appointment in the morning.']);
        }
    }

    /**
     * @param  Collection<int, User>  $people
     * @param  Collection<string, Department>  $departments
     */
    private function seedProjectsAndTasks(Collection $people, Collection $departments): void
    {
        $projects = [
            ['MetaLink CRM 3.0', 'Internal', 'Development', 'Next major release of the CRM: new pipeline board, reporting and API v2.', -40, 30],
            ['Everest Bank rollout', 'Everest Bank', 'Implementation', 'CRM rollout for 12 branches: data migration, configuration and staff training.', -25, 20],
            ['Q1 lead generation', 'Internal', 'Marketing', 'Campaigns, webinars and content to reach 600 qualified leads in Q1.', -10, 80],
            ['Enterprise pipeline push', 'Internal', 'Sales', 'Close five enterprise accounts before the end of Q1.', -30, 60],
            ['AI assistant prototype', 'Internal', 'R&D', 'Prototype an AI assistant that drafts client follow-ups inside the CRM.', -20, 45],
            ['Himalaya Retail portal', 'Himalaya Retail', 'Development', 'Customer self-service portal integrated with the CRM.', -60, -3],
        ];

        $taskTitles = [
            'Development' => ['Design the pipeline board API', 'Build the drag-and-drop board UI', 'Write migration for deal stages', 'Fix the slow contacts search', 'Add audit log to deals', 'Set up staging deploys', 'Write end-to-end tests for login', 'Review the API v2 spec', 'Optimise the dashboard queries', 'Accessibility pass on forms'],
            'Implementation' => ['Collect branch data exports', 'Map legacy fields to CRM fields', 'Run test migration', 'Configure user roles per branch', 'Prepare training slides', 'Deliver training: Kathmandu branch', 'Go-live checklist'],
            'Marketing' => ['Plan the January webinar', 'Write three case studies', 'Design the ad creatives', 'Launch the LinkedIn campaign', 'Refresh the pricing page copy'],
            'Sales' => ['Follow up with Annapurna Group', 'Prepare the enterprise demo', 'Update the pricing proposal', 'Qualify inbound leads from the webinar', 'Negotiate the Everest Bank renewal'],
            'R&D' => ['Benchmark language models', 'Build the follow-up drafting prototype', 'Collect sample client emails', 'Evaluate drafts with the sales team', 'Write the research summary'],
        ];

        foreach ($projects as [$name, $client, $departmentName, $description, $startOffset, $dueOffset]) {
            $department = $departments[$departmentName];
            $members = $people->where('department_id', $department->id)->values();
            $owner = $members->first(fn (User $user) => $user->role === Role::DepartmentHead) ?? $members->first();

            $project = Project::query()->create([
                'name' => $name,
                'client' => $client === 'Internal' ? null : $client,
                'description' => $description,
                'department_id' => $department->id,
                'owner_id' => $owner->id,
                'start_date' => today()->addDays($startOffset),
                'due_date' => today()->addDays($dueOffset),
                'status' => $dueOffset < 0 ? 'completed' : 'active',
                'priority' => $departmentName === 'Implementation' ? 'high' : 'medium',
            ]);
            $project->members()->sync($members->pluck('id'));

            foreach ($taskTitles[$departmentName] as $index => $title) {
                $assignee = $members[$index % $members->count()];
                $status = $dueOffset < 0 ? 'done' : ['done', 'done', 'in_progress', 'review', 'todo', 'todo', 'blocked', 'in_progress', 'done', 'todo'][$index % 10];
                $due = CarbonImmutable::today()->addDays(mt_rand(-8, 14));
                $estimate = [2, 4, 6, 8, 12][mt_rand(0, 4)];

                Task::query()->create([
                    'project_id' => $project->id,
                    'assignee_id' => $assignee->id,
                    'assigned_by' => $owner->id,
                    'title' => $title,
                    'description' => fake()->sentence(14),
                    'priority' => ['low', 'medium', 'medium', 'high', 'urgent'][mt_rand(0, 4)],
                    'status' => $status,
                    'due_date' => $due,
                    'estimated_hours' => $estimate,
                    'logged_hours' => $status === 'todo' ? 0 : round($estimate * mt_rand(40, 120) / 100, 1),
                    'blocked_reason' => $status === 'blocked' ? 'Waiting for access to the client environment.' : null,
                    'completed_at' => $status === 'done' ? $due->subDays(mt_rand(-2, 3))->min(now())->setTime(16, 30) : null,
                    'created_at' => now()->subDays(mt_rand(5, 40)),
                ]);
            }
        }

        $ravi = $people->firstWhere('email', 'employee@metalink.vision');
        $lead = $people->firstWhere('email', 'lead@metalink.vision');
        foreach (['Reply to client bug report #482', 'Pair with Leo on the deals module', 'Update the API docs'] as $index => $title) {
            Task::query()->create([
                'assignee_id' => $ravi->id,
                'assigned_by' => $lead->id,
                'title' => $title,
                'priority' => $index === 0 ? 'high' : 'medium',
                'status' => 'todo',
                'due_date' => today()->addDays($index),
                'estimated_hours' => 2,
            ]);
        }
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private function seedDailyReports(Collection $people): void
    {
        $done = ['Finished the API endpoint and opened a pull request.', 'Client call and follow-up notes sent.', 'Migrated 2,400 contact records and checked the results.', 'Wrote the first draft of the case study.', 'Reviewed three pull requests and fixed review comments.', 'Ran the training session for 14 branch staff.'];
        $planned = ['Address review feedback and merge.', 'Prepare the demo environment.', 'Start on the next migration batch.', 'Send the draft to marketing for review.', 'Write tests for the new module.'];

        foreach ($people as $user) {
            $days = AttendanceDay::query()->where('user_id', $user->id)->whereNotNull('clock_out_at')->latest('work_date')->limit(8)->get();

            foreach ($days as $index => $day) {
                if (mt_rand(1, 100) > 80) {
                    continue;
                }

                DailyReport::query()->create([
                    'user_id' => $user->id,
                    'report_date' => $day->work_date,
                    'completed' => $done[array_rand($done)]."\n".$done[array_rand($done)],
                    'planned' => $planned[array_rand($planned)],
                    'blockers' => mt_rand(1, 100) <= 10 ? 'Waiting on credentials from the client IT team.' : null,
                    'mood' => mt_rand(3, 5),
                    'reviewed_by' => $index > 1 ? $user->manager_id : null,
                    'reviewed_at' => $index > 1 && $user->manager_id ? $day->work_date->addDay()->setTime(10, 0) : null,
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, User>  $people
     * @param  Collection<string, Department>  $departments
     */
    private function seedEngagement(Collection $people, Collection $departments): void
    {
        $admin = $people->firstWhere('email', 'admin@metalink.vision');
        $hr = $people->firstWhere('email', 'hr@metalink.vision');
        $head = $people->firstWhere('email', 'head@metalink.vision');

        Announcement::query()->create(['author_id' => $admin->id, 'title' => 'Welcome to MetaLink People', 'body' => "Attendance, breaks, time off, schedules, tasks and reviews now live in one place inside MetaLink CRM.\n\nClock in from the top bar when you start, take your 1-hour break from the same card, and request time off from the Time off page.", 'is_pinned' => true, 'created_at' => now()->subDays(6)]);
        Announcement::query()->create(['author_id' => $hr->id, 'title' => 'Holiday calendar for next year is published', 'body' => 'You can see all company holidays on the Time off page. Remember to book annual leave at least two weeks ahead.', 'created_at' => now()->subDays(3)]);
        Announcement::query()->create(['author_id' => $head->id, 'department_id' => $departments['Development']->id, 'title' => 'Code freeze for CRM 3.0', 'body' => 'Code freeze starts two weeks before release. Only bug fixes after that, please.', 'created_at' => now()->subDay()]);

        $kudos = [
            ['lead@metalink.vision', 'employee@metalink.vision', 'helper', 'Thanks for staying late to fix the release bug!'],
            ['omar.haddad@metalink.vision', 'grace.kim@metalink.vision', 'client', 'Everest Bank loved the training session.'],
            ['james.carter@metalink.vision', 'sita.karki@metalink.vision', 'star', 'Best quarter for the team so far. Great leadership.'],
            ['chloe.dubois@metalink.vision', 'hana.sato@metalink.vision', 'idea', 'The new ad creatives doubled our click-through rate.'],
            ['mei.lin@metalink.vision', 'anita.rai@metalink.vision', 'team', 'Caught three critical bugs before release.'],
        ];
        foreach ($kudos as $index => [$from, $to, $badge, $message]) {
            Kudo::query()->create(['from_user_id' => $people->firstWhere('email', $from)->id, 'to_user_id' => $people->firstWhere('email', $to)->id, 'badge' => $badge, 'message' => $message, 'created_at' => now()->subDays($index + 1)]);
        }

        $chat = [
            ['admin@metalink.vision', 'general', 'Good morning everyone! Big week ahead.'],
            ['hr@metalink.vision', 'general', 'Reminder: please submit your daily reports before you clock out.'],
            ['noah.williams@metalink.vision', 'general', 'Anyone up for lunch at 1?'],
            ['grace.kim@metalink.vision', 'general', 'Count me in!'],
            ['head@metalink.vision', 'department:'.$departments['Development']->id, 'Stand-up moved to 10:15 today.'],
            ['lead@metalink.vision', 'department:'.$departments['Development']->id, 'PR for the pipeline board is ready for review.'],
            ['employee@metalink.vision', 'department:'.$departments['Development']->id, "I'll take it."],
        ];
        foreach ($chat as $index => [$email, $channel, $body]) {
            Message::query()->create(['sender_id' => $people->firstWhere('email', $email)->id, 'channel' => $channel, 'body' => $body, 'created_at' => now()->subMinutes((count($chat) - $index) * 17)]);
        }
        $ravi = $people->firstWhere('email', 'employee@metalink.vision');
        $sofia = $people->firstWhere('email', 'lead@metalink.vision');
        Message::query()->create(['sender_id' => $sofia->id, 'channel' => Message::directChannel($ravi->id, $sofia->id), 'body' => 'Can you look at bug #482 first thing today?', 'created_at' => now()->subHours(2)]);

        PerformanceReview::query()->create([
            'user_id' => $ravi->id,
            'reviewer_id' => $sofia->id,
            'period' => 'Q3 '.now()->year,
            'quality' => 4, 'productivity' => 4, 'teamwork' => 5, 'initiative' => 3, 'overall' => 4.0,
            'strengths' => 'Reliable, helps others and writes clean code.',
            'improvements' => 'Speak up earlier when a task is blocked.',
            'goals' => 'Own the API v2 module end to end.',
            'status' => 'acknowledged',
            'acknowledged_at' => now()->subMonths(2),
            'created_at' => now()->subMonths(2),
        ]);

        $leo = $people->firstWhere('email', 'leo.novak@metalink.vision');
        foreach (OnboardingItem::DEFAULT_CHECKLIST as $index => $title) {
            OnboardingItem::query()->create([
                'user_id' => $leo->id,
                'assigned_by' => $hr->id,
                'title' => $title,
                'due_date' => $leo->join_date->copy()->addDays($index + 1),
                'completed_at' => $index < 5 ? $leo->join_date->copy()->addDays($index)->setTime(15, 0) : null,
            ]);
        }
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private function seedServices(Collection $people): void
    {
        $assets = [
            ['MacBook Pro 14"', 'laptop'], ['MacBook Air 13"', 'laptop'], ['Dell XPS 15', 'laptop'], ['ThinkPad T14', 'laptop'],
            ['Dell 27" monitor', 'monitor'], ['LG 32" 4K monitor', 'monitor'], ['iPhone 15', 'phone'], ['Pixel 8', 'phone'],
            ['Logitech MX Keys', 'accessory'], ['Jabra headset', 'accessory'], ['Standing desk', 'furniture'], ['Figma licence', 'license'],
        ];
        $holders = $people->shuffle()->values();
        foreach ($assets as $index => [$name, $category]) {
            $holder = $index < 9 ? $holders[$index] : null;
            Asset::query()->create([
                'name' => $name,
                'asset_tag' => sprintf('MLV-%s-%03d', strtoupper(substr($category, 0, 2)), $index + 1),
                'category' => $category,
                'serial_number' => strtoupper(fake()->bothify('??####??##')),
                'assigned_to' => $holder?->id,
                'assigned_on' => $holder ? today()->subDays(mt_rand(20, 400)) : null,
                'purchased_on' => today()->subDays(mt_rand(100, 900)),
                'cost' => [1999, 1199, 1799, 1399, 329, 549, 999, 699, 119, 149, 499, 180][$index],
                'condition' => $index === 10 ? 'fair' : 'good',
                'status' => $holder ? 'assigned' : ($index === 11 ? 'available' : ($index === 10 ? 'repair' : 'available')),
            ]);
        }
        $ravi = $people->firstWhere('email', 'employee@metalink.vision');
        Asset::query()->create(['name' => 'MacBook Pro 16"', 'asset_tag' => 'MLV-LA-020', 'category' => 'laptop', 'serial_number' => 'C02XK1ABCD', 'assigned_to' => $ravi->id, 'assigned_on' => today()->subYear(), 'cost' => 2499, 'condition' => 'good', 'status' => 'assigned']);

        $expenses = [
            ['noah.williams@metalink.vision', 'Taxi to Annapurna Group', 'travel', 24.50, 'pending'],
            ['grace.kim@metalink.vision', 'Hotel for branch training', 'travel', 180.00, 'pending'],
            ['employee@metalink.vision', 'Online course: advanced Laravel', 'training', 89.00, 'approved'],
            ['hana.sato@metalink.vision', 'Stock photos', 'software', 49.00, 'approved'],
            ['sita.karki@metalink.vision', 'Client lunch', 'client', 76.40, 'rejected'],
        ];
        foreach ($expenses as $index => [$email, $title, $category, $amount, $status]) {
            $user = $people->firstWhere('email', $email);
            Expense::query()->create([
                'user_id' => $user->id, 'title' => $title, 'category' => $category, 'amount' => $amount,
                'spent_on' => today()->subDays($index * 3 + 1), 'status' => $status,
                'approver_id' => $status === 'pending' ? null : $user->manager_id,
                'decided_at' => $status === 'pending' ? null : now()->subDays($index),
                'decision_note' => $status === 'rejected' ? 'Please attach the receipt and resubmit.' : null,
            ]);
        }

        $hr = $people->firstWhere('email', 'hr@metalink.vision');
        $tickets = [
            ['employee@metalink.vision', 'Payslip for November is missing', 'payroll', 'high', 'open'],
            ['mei.lin@metalink.vision', 'VPN keeps disconnecting', 'it', 'medium', 'in_progress'],
            ['arjun.patel@metalink.vision', 'Air conditioning in meeting room 2', 'facilities', 'low', 'resolved'],
            ['leo.novak@metalink.vision', 'Need access to the staging server', 'it', 'medium', 'open'],
        ];
        foreach ($tickets as $index => [$email, $subject, $category, $priority, $status]) {
            $ticket = Ticket::query()->create([
                'user_id' => $people->firstWhere('email', $email)->id, 'subject' => $subject, 'category' => $category, 'priority' => $priority,
                'status' => $status, 'body' => fake()->paragraph(), 'assigned_to' => $status === 'open' ? null : $hr->id,
                'resolved_at' => $status === 'resolved' ? now()->subDay() : null, 'created_at' => now()->subDays($index + 1),
            ]);
            if ($status !== 'open') {
                $ticket->replies()->create(['user_id' => $hr->id, 'body' => 'Thanks, we are on it.']);
            }
        }
    }

    /**
     * Moves a date forward (or back, for negative counts) by a number of working days.
     */
    private function shiftWorkingDays(CarbonImmutable $date, int $days): CarbonImmutable
    {
        while ($date->isWeekend()) {
            $date = $date->addDay();
        }

        $step = $days < 0 ? -1 : 1;
        for ($moved = 0; $moved < abs($days);) {
            $date = $date->addDays($step);
            if (! $date->isWeekend()) {
                $moved++;
            }
        }

        return $date;
    }
}
