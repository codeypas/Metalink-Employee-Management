<div class="card">
    <div class="flex items-center justify-between border-b border-brand-100 px-5 py-4">
        <h3 class="card-title">My tasks</h3>
        <a href="{{ route('tasks.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">Open board</a>
    </div>
    <div class="divide-y divide-brand-50">
        @forelse ($tasks as $task)
            <div class="flex items-center gap-4 px-5 py-3">
                <form method="POST" action="{{ route('tasks.status', $task) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="done">
                    <button class="flex size-6 items-center justify-center rounded-full border-2 border-brand-200 text-transparent transition hover:border-emerald-500 hover:text-emerald-500" title="Mark done"><x-icon name="check" class="size-3.5" /></button>
                </form>
                <a href="{{ route('tasks.show', $task) }}" class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-brand-900">{{ $task->title }}</p>
                    <p class="truncate text-xs text-brand-500">{{ $task->project?->name ?? 'General' }} @if ($task->due_date) · <span @class(['font-semibold text-rust-600' => $task->isOverdue()])>Due {{ $task->due_date->isToday() ? 'today' : $task->due_date->format('M j') }}</span>@endif</p>
                </a>
                <x-status :value="$task->priority" />
                <x-status :value="$task->status" class="hidden sm:inline-flex" />
            </div>
        @empty
            <x-empty icon="tasks" title="No open tasks">You're all clear. New assignments will show up here.</x-empty>
        @endforelse
    </div>
</div>
