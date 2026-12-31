<x-layouts.app title="Departments">
    <x-page-header title="Departments" subtitle="Teams, heads and headcount across MetaLink Vision.">
        @if (auth()->user()->isAdmin())
            <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'new-department')"><x-icon name="plus" class="size-4" /> New department</button>
        @endif
    </x-page-header>

    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($departments as $department)
            <a href="{{ route('departments.show', $department) }}" class="card group overflow-hidden transition hover:-translate-y-0.5 hover:shadow-lg">
                <div class="h-1.5" style="background: {{ $department->color }}"></div>
                <div class="card-body">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-display text-lg font-semibold text-brand-900 group-hover:text-aqua-600">{{ $department->name }}</p>
                            <p class="mt-1 line-clamp-2 text-sm text-brand-600">{{ $department->description }}</p>
                        </div>
                        <span class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl text-white" style="background: {{ $department->color }}"><x-icon name="building" class="size-5" /></span>
                    </div>
                    <div class="mt-5 grid grid-cols-2 gap-3 text-center">
                        <div class="rounded-xl bg-brand-50 py-2"><p class="font-display text-xl font-semibold text-brand-900">{{ $department->headcount }}</p><p class="text-xs text-brand-500">People</p></div>
                        <div class="rounded-xl bg-brand-50 py-2"><p class="font-display text-xl font-semibold text-brand-900">{{ $department->active_projects }}</p><p class="text-xs text-brand-500">Active projects</p></div>
                    </div>
                    <div class="mt-4 flex items-center justify-between">
                        <div class="flex -space-x-2">@foreach ($department->users->take(6) as $member)<x-avatar :user="$member" size="xs" />@endforeach</div>
                        @if ($department->head)<p class="text-xs text-brand-500">Head: <span class="font-medium text-brand-800">{{ $department->head->name }}</span></p>@endif
                    </div>
                </div>
            </a>
        @endforeach
    </div>

    @if (auth()->user()->isAdmin())
        <x-modal name="new-department" title="New department">@include('departments._form')</x-modal>
    @endif
</x-layouts.app>
