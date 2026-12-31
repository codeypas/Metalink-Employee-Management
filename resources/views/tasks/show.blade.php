<x-layouts.app :title="$task->title">
    <x-page-header :title="$task->title" :subtitle="($task->project?->name ?? 'General task').' · assigned by '.($task->assigner?->name ?? 'system')">
        <a href="{{ route('tasks.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Board</a>
        @if (auth()->user()->isManager() && (auth()->id() === $task->assigned_by || ($task->assignee && auth()->user()->canManage($task->assignee))))
            <button class="btn-secondary" x-data x-on:click="$dispatch('open-modal', 'edit-task')"><x-icon name="pencil" class="size-4" /> Edit</button>
        @endif
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="card card-body">
                <h3 class="card-title mb-2">Details</h3>
                <p class="text-sm whitespace-pre-line text-brand-700">{{ $task->description ?: 'No description.' }}</p>
                @if ($task->status === 'blocked')
                    <div class="mt-4 rounded-xl bg-rust-50 px-4 py-3 text-sm text-rust-700"><span class="font-semibold">Blocked:</span> {{ $task->blocked_reason }}</div>
                @endif
            </div>

            <div class="card card-body">
                <h3 class="card-title mb-4">Comments</h3>
                <form method="POST" action="{{ route('tasks.comment', $task) }}" class="mb-5 flex gap-3">
                    @csrf
                    <x-avatar :user="auth()->user()" size="sm" />
                    <div class="flex-1"><textarea name="body" rows="2" class="input" placeholder="Write an update or ask a question…" required></textarea><div class="mt-2 flex justify-end"><button class="btn-teal btn-sm">Comment</button></div></div>
                </form>
                @forelse ($task->comments as $comment)
                    <div class="flex gap-3 py-3">
                        <x-avatar :user="$comment->user" size="sm" />
                        <div class="flex-1 rounded-xl bg-brand-50 px-4 py-3">
                            <p class="text-xs"><span class="font-semibold text-brand-900">{{ $comment->user->name }}</span> <span class="text-brand-400">· {{ $comment->created_at->diffForHumans() }}</span></p>
                            <p class="mt-1 text-sm whitespace-pre-line text-brand-700">{{ $comment->body }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-brand-500">No comments yet.</p>
                @endforelse
            </div>
        </div>

        <div class="space-y-6">
            <div class="card card-body space-y-3 text-sm">
                <div class="flex justify-between"><span class="text-brand-500">Status</span><x-status :value="$task->status" /></div>
                <div class="flex justify-between"><span class="text-brand-500">Priority</span><x-status :value="$task->priority" /></div>
                <div class="flex items-center justify-between"><span class="text-brand-500">Assignee</span><span class="flex items-center gap-2 font-medium text-brand-900">@if ($task->assignee)<x-avatar :user="$task->assignee" size="xs" />{{ $task->assignee->name }}@endif</span></div>
                <div class="flex justify-between"><span class="text-brand-500">Due</span><span @class(['font-medium', 'text-rust-600' => $task->isOverdue()])>{{ $task->due_date?->format('D, M j') ?? '—' }}</span></div>
                <div class="flex justify-between"><span class="text-brand-500">Hours logged</span><span class="font-medium">{{ $task->logged_hours }}@if ($task->estimated_hours) of {{ $task->estimated_hours }} estimated @endif</span></div>
                @if ($task->completed_at)<div class="flex justify-between"><span class="text-brand-500">Completed</span><span class="font-medium">{{ $task->completed_at->format('M j, g:i A') }}</span></div>@endif
            </div>

            @if ($task->assignee_id === auth()->id() || (auth()->user()->isManager() && $task->assignee && auth()->user()->canManage($task->assignee)))
                <form method="POST" action="{{ route('tasks.status', $task) }}" class="card card-body space-y-4" id="blocked" x-data="{ status: '{{ $task->status }}' }">
                    @csrf @method('PATCH')
                    <h3 class="card-title">Update progress</h3>
                    <div><label class="label">Status</label><select name="status" class="input" x-model="status">@foreach (\App\Models\Task::STATUSES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                    <div x-show="status === 'blocked'"><x-textarea label="What's blocking you?" name="blocked_reason" :value="$task->blocked_reason" rows="2" /></div>
                    <x-input label="Hours spent (adds to total)" name="hours" type="number" step="0.25" min="0" max="24" />
                    <button class="btn-primary w-full">Save progress</button>
                </form>
            @endif
        </div>
    </div>

    @if (auth()->user()->isManager())
        <x-modal name="edit-task" title="Edit task" width="max-w-2xl">
            @include('tasks._form', ['task' => $task])
            <form method="POST" action="{{ route('tasks.destroy', $task) }}" class="mt-4 border-t border-brand-100 pt-4" onsubmit="return confirm('Delete this task?')">@csrf @method('DELETE')<button class="btn-danger btn-sm"><x-icon name="trash" class="size-4" /> Delete task</button></form>
        </x-modal>
    @endif
</x-layouts.app>
