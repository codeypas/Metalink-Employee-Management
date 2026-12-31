<x-layouts.app title="Onboarding">
    <x-page-header title="Onboarding" subtitle="Checklists that get new starters productive, and leavers handed over cleanly.">
        @if (auth()->user()->isAdmin())
            <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'new-item')"><x-icon name="plus" class="size-4" /> Add task</button>
        @endif
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card">
            @php $done = $items->whereNotNull('completed_at')->count(); @endphp
            <div class="border-b border-brand-100 px-5 py-4">
                <h3 class="card-title">My checklist</h3>
                @if ($items->isNotEmpty())
                    <div class="mt-2 flex items-center gap-3"><x-progress :value="$done / $items->count() * 100" tone="green" /><span class="text-xs font-semibold whitespace-nowrap text-brand-700">{{ $done }}/{{ $items->count() }}</span></div>
                @endif
            </div>
            <div class="divide-y divide-brand-50">
                @forelse ($items as $item)
                    @include('onboarding._item', ['item' => $item])
                @empty
                    <x-empty icon="academic" title="Nothing to do here">You're all set up.</x-empty>
                @endforelse
            </div>
        </div>

        @if (auth()->user()->isAdmin())
            <div class="space-y-4 xl:col-span-2">
                <h3 class="font-display font-semibold text-brand-900">New starters and open checklists</h3>
                @forelse ($hires as $hire)
                    @php $total = $hire->onboardingItems->count(); $complete = $hire->onboardingItems->whereNotNull('completed_at')->count(); @endphp
                    <div class="card" x-data="{ open: {{ $complete < $total ? 'true' : 'false' }} }">
                        <button type="button" class="flex w-full items-center gap-4 px-5 py-4 text-left" x-on:click="open = !open">
                            <x-avatar :user="$hire" />
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-brand-900">{{ $hire->name }}</p>
                                <p class="text-xs text-brand-500">{{ $hire->job_title }} · {{ $hire->department?->name }} · joined {{ $hire->join_date?->format('M j, Y') ?? '—' }}</p>
                            </div>
                            <div class="w-40"><x-progress :value="$total ? $complete / $total * 100 : 0" tone="green" /><p class="mt-1 text-right text-xs text-brand-500">{{ $complete }}/{{ $total }} done</p></div>
                            <x-icon name="chevron-down" class="size-4 text-brand-400" />
                        </button>
                        <div x-show="open" x-transition class="border-t border-brand-100">
                            <div class="divide-y divide-brand-50">
                                @foreach ($hire->onboardingItems->sortBy('completed_at') as $item)
                                    @include('onboarding._item', ['item' => $item, 'removable' => true])
                                @endforeach
                            </div>
                            @if ($total === 0)
                                <div class="px-5 py-4"><form method="POST" action="{{ route('onboarding.checklist', $hire) }}">@csrf<button class="btn-teal btn-sm">Assign standard checklist</button></form></div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="card"><x-empty icon="users" title="No recent hires" /></div>
                @endforelse
            </div>
        @endif
    </div>

    @if (auth()->user()->isAdmin())
        <x-modal name="new-item" title="Add a checklist task">
            <form method="POST" action="{{ route('onboarding.store') }}" class="space-y-4">
                @csrf
                <x-select label="Employee" name="user_id" :options="$people" placeholder="Choose" required />
                <x-input label="Task" name="title" required placeholder="e.g. Return laptop and badge" />
                <div class="grid grid-cols-2 gap-3">
                    <x-select label="Stage" name="stage" :options="['onboarding' => 'Onboarding', 'offboarding' => 'Offboarding']" />
                    <x-input label="Due" name="due_date" type="date" />
                </div>
                <div class="flex justify-end"><button class="btn-primary">Add task</button></div>
            </form>
        </x-modal>
    @endif
</x-layouts.app>
