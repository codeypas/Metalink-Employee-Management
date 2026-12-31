@php $task ??= null; @endphp
<form method="POST" action="{{ $task ? route('tasks.update', $task) : route('tasks.store') }}" class="space-y-4">
    @csrf
    @if ($task) @method('PUT') @endif
    <x-input label="Title" name="title" :value="$task?->title" required placeholder="What needs to be done?" />
    <x-textarea label="Details" name="description" :value="$task?->description" rows="3" />
    <div class="grid gap-3 sm:grid-cols-2">
        <x-select label="Assign to" name="assignee_id" :options="$assignees" :selected="$task?->assignee_id ?? ($presetAssignee ?? null)" placeholder="Choose a person" required />
        <x-select label="Project" name="project_id" :options="$projects" :selected="$task?->project_id ?? ($presetProject ?? null)" placeholder="No project" />
    </div>
    <div class="grid gap-3 sm:grid-cols-3">
        <x-select label="Priority" name="priority" :options="\App\Models\Task::PRIORITIES" :selected="$task?->priority ?? 'medium'" />
        <x-input label="Due date" name="due_date" type="date" :value="$task?->due_date?->toDateString() ?? today()->toDateString()" />
        <x-input label="Estimate (hours)" name="estimated_hours" type="number" step="0.5" min="0" :value="$task?->estimated_hours" />
    </div>
    <div class="flex justify-end"><button class="btn-primary">{{ $task ? 'Save task' : 'Assign task' }}</button></div>
</form>
