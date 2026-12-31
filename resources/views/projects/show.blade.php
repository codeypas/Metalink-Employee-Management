<x-layouts.app :title="$project->name">
    <x-page-header :title="$project->name" :subtitle="($project->client ?? 'Internal project').($project->department ? ' · '.$project->department->name : '')">
        <a href="{{ route('projects.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Projects</a>
        @if (auth()->user()->isAdmin() || (auth()->user()->isManager() && $project->department_id === auth()->user()->department_id))
            <a href="{{ route('projects.edit', $project) }}" class="btn-secondary"><x-icon name="pencil" class="size-4" /> Edit</a>
            <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'new-task')"><x-icon name="plus" class="size-4" /> Add task</button>
        @endif
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card card-body">
            <p class="text-xs font-medium tracking-wide text-brand-500 uppercase">Progress</p>
            <p class="font-display mt-1 text-2xl font-semibold text-brand-900">{{ $project->progress() }}%</p>
            <x-progress :value="$project->progress()" :tone="$project->isAtRisk() ? 'rust' : 'aqua'" class="mt-2" />
        </div>
        <x-stat label="Status" :value="$project->isAtRisk() ? 'At risk' : str($project->status)->replace('_', ' ')->ucfirst()" icon="shield" :tone="$project->isAtRisk() ? 'rust' : 'green'" />
        <x-stat label="Due date" :value="$project->due_date?->format('M j, Y') ?? 'Not set'" :hint="$project->due_date ? $project->due_date->diffForHumans() : null" icon="calendar" tone="aqua" />
        <x-stat label="Owner" :value="$project->owner?->name ?? '—'" :hint="$project->members->count().' members'" icon="user" />
    </div>

    @if ($project->description)<div class="card card-body mb-6 text-sm text-brand-700 whitespace-pre-line">{{ $project->description }}</div>@endif

    <div class="grid gap-4 pb-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($columns as $column)
            <div class="min-w-0">
                <div class="mb-3 flex items-center justify-between px-1"><p class="font-display text-sm font-semibold text-brand-800">{{ $column['label'] }}</p><span class="rounded-full bg-brand-100 px-2 text-xs font-semibold text-brand-600">{{ $column['tasks']->count() }}</span></div>
                <div class="min-h-32 space-y-3 rounded-2xl bg-brand-100/50 p-2">
                    @foreach ($column['tasks'] as $task)
                        <a href="{{ route('tasks.show', $task) }}" class="card block p-4 hover:border-aqua-200">
                            <div class="flex items-start justify-between gap-2"><p class="text-sm font-semibold text-brand-900">{{ $task->title }}</p><x-status :value="$task->priority" /></div>
                            <div class="mt-3 flex items-center justify-between">
                                <span class="flex items-center gap-2 text-xs text-brand-600">@if ($task->assignee)<x-avatar :user="$task->assignee" size="xs" />{{ $task->assignee->firstName() }}@endif</span>
                                <span @class(['text-xs', 'font-semibold text-rust-600' => $task->isOverdue(), 'text-brand-500' => ! $task->isOverdue()])>{{ $task->due_date?->format('M j') }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    <div class="card card-body mt-2">
        <h3 class="card-title mb-3">Team</h3>
        <div class="flex flex-wrap gap-3">
            @forelse ($project->members as $member)
                <a href="{{ route('people.show', $member) }}" class="flex items-center gap-2 rounded-full bg-brand-50 py-1 pr-3 pl-1 text-sm hover:bg-brand-100"><x-avatar :user="$member" size="xs" />{{ $member->name }}</a>
            @empty
                <p class="text-sm text-brand-500">No members yet.</p>
            @endforelse
        </div>
    </div>

    @if (auth()->user()->isManager())
        <x-modal name="new-task" title="Add a task to {{ $project->name }}" width="max-w-2xl">
            @include('tasks._form', ['projects' => [$project->id => $project->name], 'presetProject' => $project->id])
        </x-modal>
    @endif
</x-layouts.app>
