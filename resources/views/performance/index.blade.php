<x-layouts.app title="Performance">
    <x-page-header title="Performance" :subtitle="$month->format('F Y').' · score out of 100, updated live from tasks, attendance, reports and reviews'">
        <form method="GET"><input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" class="input w-44" onchange="this.form.submit()"></form>
        <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'kudos')"><x-icon name="star" class="size-4" /> Give kudos</button>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6">
            @include('performance._score-card', ['score' => $score])
            <div class="card card-body">
                <h3 class="card-title mb-3">This month in numbers</h3>
                <div class="grid grid-cols-2 gap-3 text-center text-sm">
                    <div class="rounded-xl bg-brand-50 py-3"><p class="font-display text-xl font-semibold">{{ $score['stats']['tasks_done'] }}/{{ $score['stats']['tasks_assigned'] }}</p><p class="text-xs text-brand-500">Tasks done</p></div>
                    <div class="rounded-xl bg-brand-50 py-3"><p class="font-display text-xl font-semibold">{{ $score['stats']['tasks_on_time'] }}</p><p class="text-xs text-brand-500">On time</p></div>
                    <div class="rounded-xl bg-brand-50 py-3"><p class="font-display text-xl font-semibold">{{ $score['stats']['days_present'] }}/{{ $score['stats']['working_days'] }}</p><p class="text-xs text-brand-500">Days present</p></div>
                    <div class="rounded-xl bg-brand-50 py-3"><p class="font-display text-xl font-semibold">{{ $score['stats']['reports'] }}</p><p class="text-xs text-brand-500">Daily reports</p></div>
                </div>
                <p class="mt-4 text-xs text-brand-500">Weights: @foreach ($score['components'] as $scorePart){{ $scorePart['label'] }} {{ $scorePart['weight'] }}%@if (! $loop->last), @endif @endforeach</p>
            </div>
            <div class="card card-body">
                <h3 class="card-title mb-3">My reviews</h3>
                <div class="space-y-3">
                    @forelse ($reviews as $review)
                        @include('performance._review-card')
                    @empty
                        <p class="text-sm text-brand-500">No reviews yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="space-y-6 xl:col-span-2">
            @if ($leaderboard->isNotEmpty())
                <div class="card">
                    <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Team scores</h3></div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>#</th><th>Employee</th><th>Score</th><th>Tasks</th><th>Attendance</th><th>Reports</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($leaderboard as $row)
                                    @php $total = $row['score']['total']; @endphp
                                    <tr>
                                        <td class="font-semibold text-brand-400">{{ $loop->iteration }}</td>
                                        <td><span class="flex items-center gap-2"><x-avatar :user="$row['user']" size="sm" /><span><span class="font-medium text-brand-900">{{ $row['user']->name }}</span><br><span class="text-xs text-brand-500">{{ $row['user']->department?->name }}</span></span></span></td>
                                        <td><div class="flex items-center gap-2"><x-progress :value="$total" :tone="$total >= 80 ? 'green' : ($total >= 60 ? 'aqua' : 'rust')" class="w-20" /><span class="font-semibold">{{ $total }}</span></div></td>
                                        <td>{{ $row['score']['stats']['tasks_done'] }}/{{ $row['score']['stats']['tasks_assigned'] }}</td>
                                        <td>{{ $row['score']['stats']['days_present'] }}/{{ $row['score']['stats']['working_days'] }}</td>
                                        <td>{{ $row['score']['stats']['reports'] }}</td>
                                        <td class="text-right"><a href="{{ route('performance.show', $row['user']) }}" class="btn-ghost btn-sm">Open</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <div class="card card-body">
                <h3 class="card-title mb-4">Kudos wall</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    @forelse ($kudos as $kudo)
                        <div class="rounded-xl bg-gradient-to-br from-aqua-50 to-white p-4 ring-1 ring-aqua-100">
                            <div class="flex items-center gap-2"><x-avatar :user="$kudo->recipient" size="sm" /><div class="text-sm"><p class="font-semibold text-brand-900">{{ $kudo->recipient->name }}</p><p class="text-xs font-medium text-aqua-600">{{ \App\Models\Kudo::BADGES[$kudo->badge] ?? 'Kudos' }}</p></div></div>
                            <p class="mt-2 text-sm text-brand-700">“{{ $kudo->message }}”</p>
                            <p class="mt-2 text-xs text-brand-500">from {{ $kudo->sender->name }} · {{ $kudo->created_at->diffForHumans() }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-brand-500 sm:col-span-2">No kudos yet. Be the first to recognise a colleague.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <x-modal name="kudos" title="Give kudos">
        <form method="POST" action="{{ route('kudos.store') }}" class="space-y-4">
            @csrf
            <x-select label="Who deserves it?" name="to_user_id" :options="$people" placeholder="Choose a colleague" required />
            <x-select label="Badge" name="badge" :options="\App\Models\Kudo::BADGES" />
            <x-textarea label="Message" name="message" rows="3" required placeholder="What did they do well?" />
            <div class="flex justify-end"><button class="btn-primary">Send kudos</button></div>
        </form>
    </x-modal>
</x-layouts.app>
