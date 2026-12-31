<x-layouts.app title="Projects">
    <x-page-header title="Projects" subtitle="Progress is weighted by estimated hours. Projects are flagged at risk when work slips.">
        <div class="flex rounded-xl border border-brand-100 bg-white p-1">
            <a href="{{ route('projects.index') }}" @class(['tab', 'active' => ! request('status')])>All</a>
            @foreach (\App\Models\Project::STATUSES as $status)
                <a href="{{ route('projects.index', ['status' => $status]) }}" @class(['tab', 'active' => request('status') === $status])>{{ str($status)->replace('_', ' ')->ucfirst() }}</a>
            @endforeach
        </div>
        @if (auth()->user()->isManager())<a href="{{ route('projects.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> New project</a>@endif
    </x-page-header>

    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($projects as $project)
            <a href="{{ route('projects.show', $project) }}" class="card card-body flex flex-col transition hover:-translate-y-0.5 hover:shadow-lg">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-display truncate text-lg font-semibold text-brand-900">{{ $project->name }}</p>
                        <p class="text-xs text-brand-500">{{ $project->client ?? 'Internal' }} @if ($project->department) · <span style="color: {{ $project->department->color }}">{{ $project->department->name }}</span>@endif</p>
                    </div>
                    @if ($project->isAtRisk())<x-badge tone="rust"><x-icon name="warning" class="size-3" /> At risk</x-badge>@else<x-status :value="$project->status" />@endif
                </div>
                <p class="mt-3 line-clamp-2 flex-1 text-sm text-brand-600">{{ $project->description }}</p>
                <div class="mt-4 flex items-center gap-3"><x-progress :value="$project->progress()" :tone="$project->isAtRisk() ? 'rust' : 'aqua'" /><span class="text-sm font-semibold text-brand-800">{{ $project->progress() }}%</span></div>
                <div class="mt-4 flex items-center justify-between">
                    <div class="flex -space-x-2">
                        @foreach ($project->members->take(5) as $member)<x-avatar :user="$member" size="xs" />@endforeach
                        @if ($project->members->count() > 5)<span class="flex size-6 items-center justify-center rounded-full bg-brand-100 text-[10px] font-semibold text-brand-600 ring-2 ring-white">+{{ $project->members->count() - 5 }}</span>@endif
                    </div>
                    <p class="text-xs text-brand-500">{{ $project->tasks->where('status', 'done')->count() }}/{{ $project->tasks->count() }} tasks @if ($project->due_date) · due {{ $project->due_date->format('M j') }}@endif</p>
                </div>
            </a>
        @empty
            <div class="card md:col-span-2 xl:col-span-3"><x-empty icon="folder" title="No projects yet" /></div>
        @endforelse
    </div>
</x-layouts.app>
