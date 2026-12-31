<x-layouts.app :title="$project->exists ? 'Edit project' : 'New project'">
    <x-page-header :title="$project->exists ? 'Edit '.$project->name : 'New project'">
        <a href="{{ $project->exists ? route('projects.show', $project) : route('projects.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Back</a>
    </x-page-header>

    <form method="POST" action="{{ $project->exists ? route('projects.update', $project) : route('projects.store') }}" class="card max-w-3xl">
        @csrf
        @if ($project->exists) @method('PUT') @endif
        <div class="grid gap-5 p-6 sm:grid-cols-2">
            <x-input label="Project name" name="name" :value="$project->name" required class="sm:col-span-2" />
            <x-input label="Client" name="client" :value="$project->client" placeholder="Leave empty for internal work" />
            <x-select label="Department" name="department_id" :options="$departments" :selected="$project->department_id" placeholder="Cross-department" />
            <x-select label="Owner" name="owner_id" :options="$people->pluck('name', 'id')" :selected="$project->owner_id" placeholder="Choose owner" />
            <x-select label="Priority" name="priority" :options="\App\Models\Task::PRIORITIES" :selected="$project->priority" />
            <x-input label="Start date" name="start_date" type="date" :value="$project->start_date?->toDateString()" />
            <x-input label="Due date" name="due_date" type="date" :value="$project->due_date?->toDateString()" />
            <x-select label="Status" name="status" :options="collect(\App\Models\Project::STATUSES)->mapWithKeys(fn ($s) => [$s => str($s)->replace('_', ' ')->ucfirst()])" :selected="$project->status" />
            <x-textarea label="Description" name="description" :value="$project->description" rows="4" class="sm:col-span-2" />
            <div class="sm:col-span-2" x-data="{ q: '' }">
                <label class="label">Members</label>
                <input type="search" x-model="q" placeholder="Filter people…" class="input mb-2">
                @php $selected = collect(old('members', $project->members?->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id); @endphp
                <div class="grid max-h-64 gap-1 overflow-y-auto rounded-xl border border-brand-100 p-2 sm:grid-cols-2">
                    @foreach ($people as $person)
                        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-brand-50" x-show="'{{ strtolower($person->name) }}'.includes(q.toLowerCase())">
                            <input type="checkbox" name="members[]" value="{{ $person->id }}" @checked($selected->contains($person->id)) class="rounded border-brand-300 text-rust-500">
                            <span class="text-brand-800">{{ $person->name }}</span><span class="truncate text-xs text-brand-400">{{ $person->job_title }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="flex items-center justify-between border-t border-brand-100 px-6 py-4">
            @if ($project->exists)
                <button form="delete-project" class="btn-danger btn-sm"><x-icon name="trash" class="size-4" /> Delete</button>
            @else <span></span> @endif
            <button class="btn-primary">{{ $project->exists ? 'Save changes' : 'Create project' }}</button>
        </div>
    </form>
    @if ($project->exists)
        <form id="delete-project" method="POST" action="{{ route('projects.destroy', $project) }}" onsubmit="return confirm('Delete this project? Tasks stay but lose their project.')">@csrf @method('DELETE')</form>
    @endif
</x-layouts.app>
