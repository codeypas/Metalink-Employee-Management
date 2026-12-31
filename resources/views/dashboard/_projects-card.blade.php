<div class="card card-body">
    <x-card-heading icon="briefcase" :title="$title ?? 'My projects'" :href="route('projects.index')" class="border-b border-brand-100 pb-4" />
    <div class="divide-y divide-brand-100">
        @forelse ($projects as $project)
            <a href="{{ route('projects.show', $project) }}" class="group flex items-center gap-4 py-4 last:pb-0">
                <span class="icon-tile size-14 rounded-xl"><x-icon name="chart" class="size-7" /></span>
                <span class="min-w-0 flex-1">
                    <span class="flex items-start justify-between gap-3">
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-brand-900 group-hover:text-aqua-600">{{ $project->name }}</span>
                            <span class="block text-xs text-brand-500">{{ $project->tasks->count() }} {{ Str::plural('task', $project->tasks->count()) }}@if ($project->due_date) · Due {{ $project->due_date->format('M j') }}@endif</span>
                        </span>
                        @if ($project->isAtRisk())<x-badge tone="rust">At risk</x-badge>@else<x-status :value="$project->status" />@endif
                    </span>
                    <span class="mt-2 flex items-center gap-3">
                        <x-progress :value="$project->progress()" :tone="$project->isAtRisk() ? 'rust' : 'aqua'" class="h-1.5!" />
                        <span class="text-xs font-semibold text-brand-800">{{ $project->progress() }}%</span>
                    </span>
                </span>
            </a>
        @empty
            <x-empty icon="briefcase" title="No active projects" class="py-6!">Projects you join will show up here.</x-empty>
        @endforelse
    </div>
</div>
