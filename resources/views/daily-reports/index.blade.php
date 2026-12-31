<x-layouts.app title="Daily reports">
    <x-page-header title="Daily reports" subtitle="Done today, planned for tomorrow and any blockers. Takes a minute." />

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-{{ auth()->user()->isManager() ? '1' : '2' }}">
            <form method="POST" action="{{ route('daily-reports.store') }}" class="card">
                @csrf
                <div class="flex items-center justify-between border-b border-brand-100 px-5 py-4">
                    <h3 class="card-title">Today · {{ now()->format('D, M j') }}</h3>
                    @if ($today)<x-badge tone="green">Submitted {{ $today->updated_at->format('g:i A') }}</x-badge>@endif
                </div>
                <div class="space-y-4 p-5">
                    <x-textarea label="What did you complete?" name="completed" :value="$prefill['completed']" rows="4" required />
                    <x-textarea label="What's planned for tomorrow?" name="planned" :value="$prefill['planned']" rows="3" />
                    <x-textarea label="Any blockers?" name="blockers" :value="$today?->blockers" rows="2" placeholder="Your manager is alerted when you add a blocker" />
                    <div>
                        <label class="label">How was your day?</label>
                        <div class="flex gap-2" x-data="{ mood: {{ old('mood', $today?->mood ?? 0) }} }">
                            @foreach ([1 => 'Rough', 2 => 'Meh', 3 => 'Okay', 4 => 'Good', 5 => 'Great'] as $value => $label)
                                <label class="flex-1 cursor-pointer rounded-lg border px-2 py-2 text-center text-xs font-medium transition" :class="mood == {{ $value }} ? 'border-aqua-400 bg-aqua-50 text-aqua-600' : 'border-brand-100 text-brand-500 hover:border-brand-200'">
                                    <input type="radio" name="mood" value="{{ $value }}" x-model="mood" class="sr-only">{{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="flex justify-end border-t border-brand-100 px-5 py-4"><button class="btn-primary">{{ $today ? 'Update report' : 'Submit report' }}</button></div>
            </form>

            <div class="card">
                <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">My recent reports</h3></div>
                <div class="divide-y divide-brand-50">
                    @forelse ($history as $report)
                        <details class="group px-5 py-3">
                            <summary class="flex cursor-pointer items-center justify-between text-sm"><span class="font-medium text-brand-900">{{ $report->report_date->format('D, M j') }}</span>@if ($report->reviewed_at)<x-badge tone="green">Reviewed</x-badge>@else<x-badge>Submitted</x-badge>@endif</summary>
                            <div class="mt-3 space-y-2 text-sm text-brand-700">
                                <p class="whitespace-pre-line">{{ $report->completed }}</p>
                                @if ($report->review_comment)<p class="rounded-lg bg-aqua-50 px-3 py-2 text-aqua-600"><span class="font-semibold">{{ $report->reviewer?->name }}:</span> {{ $report->review_comment }}</p>@endif
                            </div>
                        </details>
                    @empty
                        <x-empty icon="report" title="No reports yet" />
                    @endforelse
                </div>
            </div>
        </div>

        @if (auth()->user()->isManager())
            <div class="space-y-6 xl:col-span-2">
                <div class="card">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-brand-100 px-5 py-4">
                        <h3 class="card-title">Team reports</h3>
                        <form method="GET" class="flex items-center gap-2"><input type="date" name="date" value="{{ $date->toDateString() }}" class="input w-44" onchange="this.form.submit()"></form>
                    </div>
                    @if ($missing->isNotEmpty())
                        <div class="border-b border-brand-50 px-5 py-3 text-sm"><span class="font-semibold text-rust-600">Not submitted ({{ $missing->count() }}):</span> <span class="text-brand-600">{{ $missing->pluck('name')->implode(', ') }}</span></div>
                    @endif
                    <div class="divide-y divide-brand-50">
                        @forelse ($team as $report)
                            <div class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <x-avatar :user="$report->user" size="sm" />
                                    <div class="flex-1"><p class="font-semibold text-brand-900">{{ $report->user->name }}</p><p class="text-xs text-brand-500">{{ $report->user->job_title }} · {{ $report->updated_at->format('g:i A') }}</p></div>
                                    @if ($report->mood)<x-badge :tone="$report->mood >= 4 ? 'green' : ($report->mood <= 2 ? 'rust' : 'gray')">Mood {{ $report->mood }}/5</x-badge>@endif
                                </div>
                                <div class="mt-3 grid gap-4 text-sm md:grid-cols-3">
                                    <div><p class="mb-1 text-xs font-semibold text-brand-500 uppercase">Done</p><p class="whitespace-pre-line text-brand-700">{{ $report->completed }}</p></div>
                                    <div><p class="mb-1 text-xs font-semibold text-brand-500 uppercase">Planned</p><p class="whitespace-pre-line text-brand-700">{{ $report->planned ?: '—' }}</p></div>
                                    <div><p class="mb-1 text-xs font-semibold text-brand-500 uppercase">Blockers</p><p class="whitespace-pre-line {{ $report->blockers ? 'font-medium text-rust-600' : 'text-brand-700' }}">{{ $report->blockers ?: 'None' }}</p></div>
                                </div>
                                @if ($report->reviewed_at)
                                    <p class="mt-3 text-xs text-emerald-700">Reviewed by {{ $report->reviewer?->name }}@if ($report->review_comment): “{{ $report->review_comment }}”@endif</p>
                                @else
                                    <form method="POST" action="{{ route('daily-reports.review', $report) }}" class="mt-3 flex gap-2">@csrf<input type="text" name="review_comment" class="input flex-1" placeholder="Feedback (optional)"><button class="btn-teal btn-sm">Mark reviewed</button></form>
                                @endif
                            </div>
                        @empty
                            <x-empty icon="report" title="No reports for this day yet" />
                        @endforelse
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>
