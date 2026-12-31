<x-layouts.app :title="$department->name">
    <x-page-header :title="$department->name" :subtitle="$department->description">
        <a href="{{ route('departments.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Departments</a>
        @if (auth()->user()->isAdmin())
            <button class="btn-secondary" x-data x-on:click="$dispatch('open-modal', 'edit-department')"><x-icon name="pencil" class="size-4" /> Edit</button>
        @endif
    </x-page-header>

    @php $present = $today->whereNotNull('clock_in_at')->count(); $onBreak = $today->filter(fn ($day) => $day->isOnBreak())->count(); @endphp
    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
        <x-stat label="People" :value="$department->users->count()" icon="users" />
        <x-stat label="Clocked in today" :value="$present" :hint="$onBreak.' on break'" icon="clock" tone="green" />
        <x-stat label="Projects" :value="$department->projects->count()" icon="folder" tone="aqua" />
        <x-stat label="Open tasks" :value="$openTasks" icon="tasks" tone="amber" />
        <x-stat label="Overdue" :value="$overdueTasks" icon="warning" tone="rust" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Team today</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Clocked in</th></tr></thead>
                    <tbody>
                        @foreach ($department->users as $member)
                            @php $day = $today->get($member->id); @endphp
                            <tr>
                                <td><a href="{{ route('people.show', $member) }}" class="flex items-center gap-2 font-medium text-brand-900 hover:text-aqua-600"><x-avatar :user="$member" size="sm" />{{ $member->name }} @if ($department->head_user_id === $member->id)<x-badge tone="teal">Head</x-badge>@endif</a></td>
                                <td class="text-brand-600">{{ $member->job_title }}</td>
                                <td>
                                    @if (! $day || ! $day->clock_in_at)<x-badge>Not in</x-badge>
                                    @elseif ($day->isOnBreak())<x-badge tone="amber">On break</x-badge>
                                    @elseif ($day->isOpen())<x-badge tone="green">Working</x-badge>
                                    @else<x-badge tone="teal">Clocked out</x-badge>@endif
                                </td>
                                <td class="tabular-nums text-brand-600">{{ $day?->clock_in_at?->format('g:i A') ?? '—' }} @if ($day?->is_late)<x-badge tone="rust">Late</x-badge>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-body">
            <h3 class="card-title mb-3">Projects</h3>
            <div class="space-y-4">
                @forelse ($department->projects as $project)
                    <a href="{{ route('projects.show', $project) }}" class="block">
                        <div class="flex items-center justify-between text-sm"><span class="font-medium text-brand-900">{{ $project->name }}</span><span class="font-semibold text-brand-700">{{ $project->progress() }}%</span></div>
                        <x-progress :value="$project->progress()" :tone="$project->isAtRisk() ? 'rust' : 'aqua'" class="mt-1.5" />
                    </a>
                @empty
                    <p class="text-sm text-brand-500">No projects yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    @if (auth()->user()->isAdmin())
        <x-modal name="edit-department" title="Edit {{ $department->name }}">
            @include('departments._form', ['department' => $department])
            <form method="POST" action="{{ route('departments.destroy', $department) }}" class="mt-4 border-t border-brand-100 pt-4" onsubmit="return confirm('Delete this department? People in it will have no department.')">@csrf @method('DELETE')<button class="btn-danger btn-sm"><x-icon name="trash" class="size-4" /> Delete department</button></form>
        </x-modal>
    @endif
</x-layouts.app>
