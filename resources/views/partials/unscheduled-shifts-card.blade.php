{{-- Unscheduled shifts waiting for the manager: start, end, hours and the decision. Used on Home and Approvals. --}}
@php use App\Support\Duration; @endphp
<div class="card card-body {{ $class ?? '' }}">
    <x-card-heading icon="clock" title="Unscheduled shifts" subtitle="Only approved shifts are added to pay.">
        <x-badge :tone="$unscheduledShifts->isEmpty() ? 'gray' : 'amber'">{{ $unscheduledShifts->count() }} to review</x-badge>
    </x-card-heading>
    <div class="mt-3 divide-y divide-brand-100">
        @forelse ($unscheduledShifts as $shift)
            <form method="POST" action="{{ route('unscheduled-shifts.decide', $shift) }}" class="py-3 last:pb-0" x-data="{ adjust: false }">
                @csrf
                <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                    <div class="flex min-w-56 flex-1 items-center gap-3">
                        <x-avatar :user="$shift->user" size="sm" />
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-brand-900">{{ $shift->user->name }} <span class="font-normal text-brand-500">· {{ $shift->started_at->format('D, M j') }}</span></p>
                            <p class="text-xs text-brand-500">“{{ $shift->reason }}”</p>
                        </div>
                    </div>
                    <dl class="flex gap-6 text-sm">
                        <div><dt class="text-xs text-brand-500">Start</dt><dd class="font-semibold text-brand-900">{{ $shift->started_at->format('g:i A') }}</dd></div>
                        <div><dt class="text-xs text-brand-500">End</dt><dd class="font-semibold text-brand-900">@if ($shift->ended_at){{ $shift->ended_at->format('g:i A') }}@else<span class="text-emerald-700">Working now</span>@endif</dd></div>
                        <div><dt class="text-xs text-brand-500">Break</dt><dd class="font-semibold text-brand-900">{{ Duration::minutes(intdiv($shift->break_seconds, 60)) }}</dd></div>
                        <div><dt class="text-xs text-brand-500">Total</dt><dd class="font-semibold text-brand-900">{{ $shift->ended_at ? Duration::hm($shift->worked_seconds) : '—' }}</dd></div>
                    </dl>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn-ghost btn-sm" x-on:click="adjust = ! adjust" :aria-expanded="adjust"><x-icon name="pencil" class="size-4" /> Adjust times</button>
                        <button name="decision" value="reject" class="btn-danger btn-sm" formnovalidate><x-icon name="x" class="size-4" /> Reject</button>
                        <button name="decision" value="approve" class="btn-primary btn-sm" @if (! $shift->ended_at) :disabled="! adjust" title="Wait until the shift ends, or adjust the times" @endif><x-icon name="check" class="size-4" /> Approve</button>
                    </div>
                </div>
                <fieldset x-show="adjust" x-cloak :disabled="! adjust" class="mt-3 grid grid-cols-3 gap-3 rounded-xl bg-brand-50 p-3 sm:max-w-md">
                    <label class="text-xs font-medium text-brand-700">Start<input type="time" name="start_time" value="{{ $shift->started_at->format('H:i') }}" class="input mt-1" required></label>
                    <label class="text-xs font-medium text-brand-700">End<input type="time" name="end_time" value="{{ $shift->ended_at?->format('H:i') }}" class="input mt-1" required></label>
                    <label class="text-xs font-medium text-brand-700">Break (min)<input type="number" name="break_minutes" min="0" max="600" value="{{ intdiv($shift->break_seconds, 60) }}" class="input mt-1" required></label>
                </fieldset>
            </form>
        @empty
            <p class="py-3 text-sm text-brand-500">No unscheduled shifts waiting.</p>
        @endforelse
    </div>
</div>
