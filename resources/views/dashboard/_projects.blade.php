@if ($projects->isNotEmpty())
    <div class="card card-body">
        <div class="mb-4 flex items-center justify-between">
            <h3 class="card-title">{{ $title ?? 'My projects' }}</h3>
            <a href="{{ route('projects.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">All projects</a>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($projects as $project)
                <a href="{{ route('projects.show', $project) }}" class="rounded-xl border border-brand-100 p-4 transition hover:border-aqua-200 hover:bg-aqua-50/40">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-semibold text-brand-900">{{ $project->name }}</p>
                        @if ($project->isAtRisk())<x-badge tone="rust">At risk</x-badge>@else<x-status :value="$project->status" />@endif
                    </div>
                    <p class="mt-1 text-xs text-brand-500">{{ $project->tasks->count() }} tasks @if ($project->due_date) · due {{ $project->due_date->format('M j') }}@endif</p>
                    <div class="mt-3 flex items-center gap-3">
                        <x-progress :value="$project->progress()" :tone="$project->isAtRisk() ? 'rust' : 'aqua'" />
                        <span class="text-xs font-semibold text-brand-700">{{ $project->progress() }}%</span>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
@endif
