<x-layouts.app title="People">
    <x-page-header title="People" :subtitle="$people->total().' people in the directory'">
        @if (auth()->user()->isAdmin())
            <a href="{{ route('people.export') }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Export CSV</a>
            <a href="{{ route('people.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> Add employee</a>
        @endif
    </x-page-header>

    <form method="GET" class="card card-body mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="relative lg:col-span-2">
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-brand-400" />
            <input type="search" name="q" value="{{ request('q') }}" class="input pl-9" placeholder="Search by name, email, job title or employee ID">
        </div>
        <x-select name="department" :options="$departments" :selected="request('department')" placeholder="All departments" onchange="this.form.submit()" />
        @if (auth()->user()->isAdmin())
            <x-select name="status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :selected="request('status')" placeholder="Any status" onchange="this.form.submit()" />
        @endif
    </form>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
        @forelse ($people as $person)
            <a href="{{ route('people.show', $person) }}" @class(['card card-body flex items-center gap-4 transition hover:-translate-y-0.5 hover:shadow-lg', 'opacity-60' => $person->status !== 'active'])>
                <x-avatar :user="$person" size="lg" />
                <div class="min-w-0 flex-1">
                    <p class="truncate font-semibold text-brand-900">{{ $person->name }}</p>
                    <p class="truncate text-sm text-brand-600">{{ $person->job_title ?? $person->role->label() }}</p>
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                        @if ($person->department)<span class="badge text-white" style="background: {{ $person->department->color }}">{{ $person->department->name }}</span>@endif
                        @if ($person->status !== 'active')<x-badge>Inactive</x-badge>@endif
                    </div>
                </div>
            </a>
        @empty
            <div class="card sm:col-span-2 lg:col-span-3 2xl:col-span-4"><x-empty icon="users" title="No one matches your search" /></div>
        @endforelse
    </div>
    <div class="mt-6">{{ $people->links() }}</div>
</x-layouts.app>
