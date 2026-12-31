<x-layouts.app title="Tasks">
    <x-page-header title="Tasks" :subtitle="$view === 'team' ? 'Allocate daily work and track progress across your team.' : 'Your work, from to-do to done.'">
        @if (auth()->user()->isManager())
            <div class="flex rounded-xl border border-brand-100 bg-white p-1">
                <a href="{{ route('tasks.index') }}" @class(['tab', 'active' => $view === 'mine'])>My board</a>
                <a href="{{ route('tasks.index', ['view' => 'team']) }}" @class(['tab', 'active' => $view === 'team'])>Team tasks</a>
            </div>
            <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'new-task')"><x-icon name="plus" class="size-4" /> Assign task</button>
        @endif
    </x-page-header>

    @if ($view === 'team')
        <form method="GET" class="card card-body mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <input type="hidden" name="view" value="team">
            <x-select name="assignee" :options="$assignees" :selected="request('assignee')" placeholder="Everyone" />
            <x-select name="project" :options="$projects" :selected="request('project')" placeholder="All projects" />
            <x-select name="status" :options="\App\Models\Task::STATUSES" :selected="request('status')" placeholder="Any status" />
            <label class="flex items-center gap-2 text-sm text-brand-700"><input type="checkbox" name="overdue" value="1" @checked(request('overdue')) class="rounded border-brand-300 text-rust-500"> Overdue only</label>
            <button class="btn-teal">Filter</button>
        </form>

        <div class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Task</th><th>Assignee</th><th>Project</th><th>Priority</th><th>Due</th><th>Hours</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($tasks as $task)
                            <tr>
                                <td><a href="{{ route('tasks.show', $task) }}" class="font-medium text-brand-900 hover:text-aqua-600">{{ $task->title }}</a>@if ($task->status === 'blocked')<p class="text-xs text-rust-600">{{ $task->blocked_reason }}</p>@endif</td>
                                <td><span class="flex items-center gap-2">@if ($task->assignee)<x-avatar :user="$task->assignee" size="xs" />{{ $task->assignee->name }}@endif</span></td>
                                <td class="text-brand-600">{{ $task->project?->name ?? '—' }}</td>
                                <td><x-status :value="$task->priority" /></td>
                                <td @class(['font-semibold text-rust-600' => $task->isOverdue()])>{{ $task->due_date?->format('M j') ?? '—' }}</td>
                                <td class="tabular-nums text-brand-600">{{ $task->logged_hours }}@if ($task->estimated_hours) / {{ $task->estimated_hours }}@endif</td>
                                <td><x-status :value="$task->status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><x-empty icon="tasks" title="No tasks match" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif (collect($columns)->every(fn ($column) => $column['tasks']->isEmpty()))
        <div class="card"><x-empty icon="tasks" title="No tasks yet">Tasks assigned to you will appear here, grouped from to-do to done.</x-empty></div>
    @else
        <div class="grid gap-4 pb-4 sm:grid-cols-2 xl:grid-cols-5">
            @foreach ($columns as $status => $column)
                <div class="min-w-0">
                    <div class="mb-3 flex items-center justify-between px-1">
                        <p class="font-display text-sm font-semibold text-brand-800">{{ $column['label'] }}</p>
                        <span class="rounded-full bg-brand-100 px-2 text-xs font-semibold text-brand-600">{{ $column['tasks']->count() }}</span>
                    </div>
                    <div class="space-y-3 rounded-2xl bg-brand-100/50 p-2 min-h-32">
                        @foreach ($column['tasks'] as $task)
                            <div class="card p-4" x-data="{ menu: false }">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ route('tasks.show', $task) }}" class="text-sm font-semibold text-brand-900 hover:text-aqua-600">{{ $task->title }}</a>
                                    <x-status :value="$task->priority" />
                                </div>
                                <p class="mt-1 text-xs text-brand-500">{{ $task->project?->name ?? 'General' }}</p>
                                <div class="mt-3 flex items-center justify-between">
                                    <span @class(['text-xs', 'font-semibold text-rust-600' => $task->isOverdue(), 'text-brand-500' => ! $task->isOverdue()])>{{ $task->due_date ? 'Due '.$task->due_date->format('M j') : 'No due date' }}</span>
                                    <div class="relative">
                                        <button class="btn-ghost btn-sm" x-on:click="menu = !menu">Move <x-icon name="chevron-down" class="size-3" /></button>
                                        <div x-show="menu" x-cloak x-on:click.outside="menu = false" class="card absolute right-0 z-10 mt-1 w-40 p-1">
                                            @foreach (\App\Models\Task::STATUSES as $value => $label)
                                                @continue($value === $task->status || $value === 'blocked')
                                                <form method="POST" action="{{ route('tasks.status', $task) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $value }}"><button class="block w-full rounded-lg px-3 py-1.5 text-left text-sm text-brand-700 hover:bg-brand-50">{{ $label }}</button></form>
                                            @endforeach
                                            <a href="{{ route('tasks.show', $task) }}#blocked" class="block rounded-lg px-3 py-1.5 text-sm text-rust-600 hover:bg-rust-50">Mark blocked…</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if (auth()->user()->isManager())
        <x-modal name="new-task" title="Assign a task" width="max-w-2xl">
            @include('tasks._form')
        </x-modal>
    @endif
</x-layouts.app>
