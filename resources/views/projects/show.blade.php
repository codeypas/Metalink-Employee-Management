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
            <p class="mt-2 text-xs text-brand-500">{{ $project->reported_progress !== null ? 'Reported by the team' : 'From finished tasks' }} · tasks {{ $project->taskProgress() }}% done</p>
        </div>
        <x-stat label="Status" :value="$project->isAtRisk() ? 'At risk' : str($project->status)->replace('_', ' ')->ucfirst()" icon="shield" :tone="$project->isAtRisk() ? 'rust' : 'green'" />
        <x-stat label="Due date" :value="$project->due_date?->format('M j, Y') ?? 'Not set'" :hint="$project->due_date ? $project->due_date->diffForHumans() : null" icon="calendar" tone="aqua" />
        <x-stat label="Owner" :value="$project->owner?->name ?? '—'" :hint="$project->members->count().' '.Str::plural('member', $project->members->count())" icon="user" />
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

    <div id="updates" class="mt-2 mb-6 grid scroll-mt-24 gap-6 lg:grid-cols-5">
        @if ($canPostUpdate)
            <form method="POST" action="{{ route('projects.updates.store', $project) }}" class="card lg:col-span-2 self-start">
                @csrf
                <div class="card-header">
                    <h3 class="card-title">Today's update</h3>
                    <span class="text-xs text-brand-500">{{ today()->format('D, M j') }}</span>
                </div>
                <div class="space-y-4 p-5" x-data="{ progress: {{ (int) old('progress', $myUpdateToday?->progress ?? $project->progress()) }} }">
                    <x-textarea label="What did you do today?" name="summary" rows="4" :value="$myUpdateToday?->summary" placeholder="Finished the login screen, fixed two bugs in checkout…" required />
                    <div class="grid grid-cols-2 gap-3">
                        <x-input label="Hours spent" name="hours" type="number" step="0.25" min="0" max="24" :value="$myUpdateToday?->hours" placeholder="e.g. 6" />
                        <x-select label="Project status" name="status" :options="collect(\App\Models\Project::STATUSES)->mapWithKeys(fn ($status) => [$status => str($status)->replace('_', ' ')->ucfirst()])" :selected="$myUpdateToday?->status ?? $project->status" />
                    </div>
                    <div>
                        <label for="progress" class="label flex justify-between"><span>Project progress</span><span class="font-semibold text-brand-900" x-text="progress + '%'"></span></label>
                        <input id="progress" type="range" name="progress" min="0" max="100" step="5" x-model="progress" class="w-full accent-rust-500">
                    </div>
                    <x-textarea label="Blockers (optional)" name="blockers" rows="2" :value="$myUpdateToday?->blockers" placeholder="Anything stopping you? The owner is alerted." />
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-xs text-brand-500">{{ $myUpdateToday ? 'You can edit today\'s entry until midnight.' : 'One entry per day, editable until midnight.' }}</span>
                        <button class="btn-primary">{{ $myUpdateToday ? 'Save changes' : 'Post update' }}</button>
                    </div>
                </div>
            </form>
        @endif

        <div @class(['card', 'lg:col-span-3' => $canPostUpdate, 'lg:col-span-5' => ! $canPostUpdate])>
            <div class="card-header"><h3 class="card-title">Update log</h3><span class="text-xs text-brand-500">Latest {{ $updates->count() }}</span></div>
            <ul class="divide-y divide-brand-50">
                @forelse ($updates as $update)
                    <li class="flex gap-3 px-5 py-4">
                        <x-avatar :user="$update->user" size="sm" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="font-medium text-brand-900">{{ $update->user->name }}</span>
                                <span class="text-xs text-brand-500">{{ $update->update_date->isToday() ? 'Today' : $update->update_date->format('D, M j') }}@if ($update->hours) · {{ \Illuminate\Support\Number::format((float) $update->hours, maxPrecision: 2) }}h @endif</span>
                                @if ($update->progress !== null)<x-badge tone="aqua">{{ $update->progress }}%</x-badge>@endif
                                @if ($update->status)<x-status :value="$update->status" />@endif
                            </div>
                            <p class="mt-1 text-sm whitespace-pre-line text-brand-700">{{ $update->summary }}</p>
                            @if ($update->blockers)
                                <p class="mt-2 rounded-lg bg-rust-50 px-3 py-2 text-sm text-rust-700"><span class="font-semibold">Blocker:</span> {{ $update->blockers }}</p>
                            @endif
                        </div>
                    </li>
                @empty
                    <li><x-empty icon="folder" title="No updates yet">Team members post what they did each day here.</x-empty></li>
                @endforelse
            </ul>
        </div>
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
