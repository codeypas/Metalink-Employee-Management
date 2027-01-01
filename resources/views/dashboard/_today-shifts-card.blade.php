{{-- Everyone working today: name, post, start and end. Shown on every Home page. --}}
<div class="card card-body flex flex-col xl:min-h-76 xl:flex-1 xl:basis-0 {{ $class ?? '' }}">
    <x-card-heading icon="users" title="Today's shifts" :subtitle="now()->format('D, j F').' · '.$todayShifts->unique('user_id')->count().' '.Str::plural('person', $todayShifts->unique('user_id')->count())" :href="route('schedule.index')" link="Schedule" class="mb-2" />
    <ul class="-mx-2 max-h-80 divide-y divide-brand-100 overflow-y-auto px-2 xl:max-h-none xl:min-h-0 xl:flex-1">
        @forelse ($todayShifts as $shift)
            <li class="flex items-center gap-3 py-2.5">
                <x-avatar :user="$shift->user" size="sm" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-brand-900">{{ $shift->user->name }}@if ($shift->user->is(auth()->user())) <span class="font-normal text-brand-500">(you)</span>@endif</p>
                    <p class="truncate text-xs text-brand-500">{{ $shift->user->job_title ?? $shift->position ?? 'Team member' }}</p>
                </div>
                <div class="shrink-0 text-right">
                    <p class="text-xs font-semibold whitespace-nowrap text-brand-900 tabular-nums">{{ $shift->starts_at->format('g:i A') }} – {{ $shift->ends_at->format('g:i A') }}</p>
                    @if ($shift->ends_at->isPast())
                        <p class="text-[11px] text-brand-500">Finished</p>
                    @elseif ($shift->starts_at->isFuture())
                        <p class="text-[11px] text-amber-700">Starts later</p>
                    @else
                        <p class="text-[11px] font-semibold text-emerald-700">On now</p>
                    @endif
                </div>
            </li>
        @empty
            <li class="py-3 text-sm text-brand-500">No one is scheduled today.</li>
        @endforelse
    </ul>
</div>
