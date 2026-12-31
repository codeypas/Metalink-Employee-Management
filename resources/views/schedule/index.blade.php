<x-layouts.app title="Schedule">
    <div x-data="{
            form: { id: null, user_id: '', date: '', start_time: '09:00', end_time: '18:00', break_minutes: 60, position: '', location: '', notes: '', is_published: false, publish: true },
            newShift(userId, date) { this.form = { id: null, user_id: userId ?? '', date: date, start_time: '09:00', end_time: '18:00', break_minutes: 60, position: '', location: '', notes: '', is_published: false, publish: true }; $dispatch('open-modal', 'shift'); },
            editShift(shift) { this.form = shift; $dispatch('open-modal', 'shift'); },
         }">
        <x-page-header title="Schedule" :subtitle="'Week of '.$weekStart->format('F j, Y')">
            <a href="{{ route('schedule.availability') }}" class="btn-ghost"><x-icon name="calendar" class="size-4" /> My availability</a>
            @if ($canEdit && $weekLocked)
                <x-badge tone="gray"><x-icon name="lock" class="size-3.5" /> Past week, read only</x-badge>
            @elseif ($canEdit)
                <form method="POST" action="{{ route('schedule.copy') }}">@csrf<input type="hidden" name="week" value="{{ $weekStart->toDateString() }}"><button class="btn-secondary"><x-icon name="swap" class="size-4" /> Copy last week</button></form>
                <button class="btn-secondary" x-on:click="newShift(null, '{{ $firstOpenDay }}')"><x-icon name="plus" class="size-4" /> Add shift</button>
                <form method="POST" action="{{ route('schedule.publish') }}">@csrf<input type="hidden" name="week" value="{{ $weekStart->toDateString() }}"><button class="btn-primary" @disabled(! $totals['drafts'])><x-icon name="megaphone" class="size-4" /> Publish {{ $totals['drafts'] ? "({$totals['drafts']})" : '' }}</button></form>
            @endif
        </x-page-header>

        @if ($canEdit && ! $weekLocked && $totals['drafts'])
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <span><strong>{{ $totals['drafts'] }} draft {{ Str::plural('shift', $totals['drafts']) }} this week.</strong> Staff cannot see drafts on their schedule or dashboard until you publish.</span>
                <form method="POST" action="{{ route('schedule.publish') }}">@csrf<input type="hidden" name="week" value="{{ $weekStart->toDateString() }}"><button class="btn-primary btn-sm"><x-icon name="megaphone" class="size-4" /> Publish and notify</button></form>
            </div>
        @endif

        @if (auth()->user()->isManager())
            <div class="card mb-5">
                <div class="card-header">
                    <div class="flex items-center gap-2">
                        <span @class(['size-2 rounded-full', 'animate-pulse bg-emerald-500' => $onShiftNow->isNotEmpty(), 'bg-brand-300' => $onShiftNow->isEmpty()])></span>
                        <h2 class="card-title">On shift now</h2>
                        <x-badge tone="gray">{{ $onShiftNow->count() }}</x-badge>
                    </div>
                    <span class="text-xs text-brand-500">Live from the time clock</span>
                </div>
                @if ($onShiftNow->isEmpty())
                    <p class="px-5 py-4 text-sm text-brand-500">No one in your team is clocked in right now.</p>
                @else
                    <ul class="divide-y divide-brand-50">
                        @foreach ($onShiftNow as $record)
                            <li class="flex flex-wrap items-center gap-3 px-5 py-3">
                                <x-avatar :user="$record->user" size="sm" />
                                <div class="min-w-0 flex-1">
                                    <p class="flex items-center gap-1.5 font-medium text-brand-900"><span @class(['size-2 shrink-0 rounded-full sm:hidden', 'bg-amber-500' => $record->isOnBreak(), 'bg-emerald-500' => ! $record->isOnBreak()]) aria-hidden="true"></span><span class="truncate">{{ $record->user->name }}</span></p>
                                    <p class="text-xs text-brand-500">
                                        Started {{ $record->clock_in_at->format($record->work_date->isToday() ? 'g:i A' : 'D j M, g:i A') }}
                                        · {{ \App\Support\Duration::hm($record->currentWorkedSeconds()) }} worked
                                        @if ($record->is_late) · <span class="text-rust-600">{{ $record->lateLabel() }}</span>@endif
                                    </p>
                                </div>
                                <span class="hidden sm:inline-flex">
                                    @if ($record->isOnBreak())
                                        <x-badge tone="amber">On break</x-badge>
                                    @else
                                        <x-badge tone="green">Working</x-badge>
                                    @endif
                                </span>
                                <x-attendance-manage :person="$record->user" :record="$record" class="btn-secondary btn-sm">End or edit</x-attendance-manage>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        @if ($myRequests->isNotEmpty())
            <div class="card mb-5">
                <div class="card-header"><h2 class="card-title">My requests</h2></div>
                <ul class="divide-y divide-brand-50">
                    @foreach ($myRequests as $swapRequest)
                        <li class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-brand-900">{{ $swapRequest->typeLabel() }} · {{ $swapRequest->shift->starts_at->format('D j M, g:i A') }}</p>
                                <p class="text-xs text-brand-500">{{ $swapRequest->summary() }}</p>
                            </div>
                            <x-status :value="$swapRequest->status" />
                            @if ($swapRequest->status === 'pending')
                                <form method="POST" action="{{ route('schedule.swap.cancel', $swapRequest) }}">@csrf<button class="btn-ghost btn-sm">Withdraw</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="mb-5 flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-1 rounded-xl border border-brand-100 bg-white p-1">
                <a href="{{ route('schedule.index', ['week' => $weekStart->subWeek()->toDateString(), 'department' => $departmentId]) }}" class="btn-ghost btn-sm" aria-label="Previous"><x-icon name="chevron-left" class="size-4" /></a>
                <a href="{{ route('schedule.index', ['department' => $departmentId]) }}" class="btn-ghost btn-sm">This week</a>
                <a href="{{ route('schedule.index', ['week' => $weekStart->addWeek()->toDateString(), 'department' => $departmentId]) }}" class="btn-ghost btn-sm" aria-label="Next"><x-icon name="chevron-right" class="size-4" /></a>
            </div>
            @if (auth()->user()->isAdmin())
                <form method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
                    <select name="department" class="input w-52" onchange="this.form.submit()">
                        <option value="">All departments</option>
                        @foreach ($departments as $department)<option value="{{ $department->id }}" @selected($departmentId == $department->id)>{{ $department->name }}</option>@endforeach
                    </select>
                </form>
            @endif
            @if ($canEdit)
                <div class="ml-auto flex flex-wrap gap-2 text-sm">
                    <x-badge tone="gray">{{ $totals['hours'] }} scheduled hours</x-badge>
                    <x-badge tone="aqua">Labour cost {{ \App\Support\Money::format($totals['cost']) }}</x-badge>
                    @if ($totals['open'])<x-badge tone="amber">{{ $totals['open'] }} open shift(s)</x-badge>@endif
                </div>
            @endif
        </div>

        {{-- Phones: one card per day --}}
        <div class="space-y-3 md:hidden" x-data="{ mineOnly: {{ $canEdit ? 'false' : 'true' }} }">
            <div class="flex rounded-xl border border-brand-100 bg-white p-1 text-sm font-medium" role="tablist">
                <button type="button" class="flex-1 rounded-lg py-1.5" :class="mineOnly ? 'bg-brand-800 text-white' : 'text-brand-600'" x-on:click="mineOnly = true" role="tab" :aria-selected="mineOnly">My shifts</button>
                <button type="button" class="flex-1 rounded-lg py-1.5" :class="! mineOnly ? 'bg-brand-800 text-white' : 'text-brand-600'" x-on:click="mineOnly = false" role="tab" :aria-selected="! mineOnly">Everyone</button>
            </div>
            @foreach ($days as $day)
                @php
                    $dayLocked = \App\Models\Shift::isPastDay($day);
                    $dayShifts = $grid->filter(fn ($cell, $key) => str_ends_with($key, '|'.$day->toDateString()))->flatten();
                    $dayOpen = $openShifts->get($day->toDateString(), collect());
                @endphp
                <section @class(['card overflow-hidden', 'ring-2 ring-aqua-300' => $day->isToday(), 'opacity-80' => $dayLocked])>
                    <header class="flex items-center justify-between border-b border-brand-100 px-4 py-2.5">
                        <h3 class="flex items-center gap-2 font-semibold text-brand-900">
                            {{ $day->format('l j M') }}
                            @if ($day->isToday())<x-badge tone="aqua">Today</x-badge>@endif
                            @if ($dayLocked)<x-icon name="lock" class="size-3.5 text-brand-400" />@endif
                        </h3>
                        @if ($canEdit && ! $dayLocked && $schedulable->isNotEmpty())
                            <button type="button" class="btn-ghost btn-sm" x-on:click="newShift(null, '{{ $day->toDateString() }}')"><x-icon name="plus" class="size-4" /> Add</button>
                        @endif
                    </header>
                    @php $hasMine = $dayShifts->contains('user_id', auth()->id()); @endphp
                    @if ($dayShifts->isEmpty() && $dayOpen->isEmpty())
                        <p class="px-4 py-3 text-sm text-brand-400">No shifts</p>
                    @elseif (! $hasMine)
                        <p class="px-4 py-3 text-sm text-brand-400" x-show="mineOnly">Day off</p>
                    @endif
                    <ul class="divide-y divide-brand-50">
                        @foreach ($dayShifts as $shift)
                            @php
                                $mine = $shift->user_id === auth()->id();
                                $actual = $actuals->get($shift->user_id.'|'.$day->toDateString());
                            @endphp
                            <li class="flex items-center gap-3 px-4 py-3" @unless ($mine) x-show="! mineOnly" @endunless>
                                <span @class(['h-10 w-1 shrink-0 rounded-full', 'bg-rust-500' => $mine && $shift->is_published, 'bg-brand-700' => ! $mine && $shift->is_published, 'border border-dashed border-brand-400' => ! $shift->is_published])></span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-brand-900">{{ $shift->starts_at->format('g:i A') }} – {{ $shift->ends_at->format('g:i A') }} @if (! $shift->is_published)<x-badge tone="gray">Draft</x-badge>@endif</p>
                                    <p class="truncate text-xs text-brand-500">{{ $mine ? 'You' : $shift->user->name }} · {{ $shift->position ?? $shift->paidHours().'h' }}</p>
                                    @if ($actual?->clock_in_at)
                                        <p @class(['mt-0.5 text-xs font-medium', 'text-emerald-700' => $actual->isOpen(), 'text-brand-600' => ! $actual->isOpen()])>
                                            <span @class(['text-rust-600' => $actual->is_late])>In {{ $actual->clock_in_at->format('g:i A') }}</span>
                                            · {{ $actual->clock_out_at ? 'Out '.$actual->clock_out_at->format('g:i A') : ($actual->isOnBreak() ? 'On break' : 'Working') }}
                                        </p>
                                    @endif
                                </div>
                                @if ($schedulable->contains($shift->user_id) && ! $dayLocked)
                                    <button type="button" class="btn-ghost btn-sm" x-on:click="editShift({{ Js::from($shift->formPayload()) }})">Edit</button>
                                @elseif ($mine && $shift->starts_at->isFuture())
                                    <button type="button" class="btn-secondary btn-sm" x-on:click="$dispatch('request-shift-change', {{ Js::from($shift->requestPayload()) }})">Change</button>
                                @endif
                            </li>
                        @endforeach
                        @foreach ($dayOpen as $shift)
                            <li class="flex items-center gap-3 bg-amber-50/50 px-4 py-3">
                                <span class="h-10 w-1 shrink-0 rounded-full border border-dashed border-amber-400"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-brand-900">{{ $shift->starts_at->format('g:i A') }} – {{ $shift->ends_at->format('g:i A') }}</p>
                                    <p class="text-xs text-amber-700">Open shift · {{ $shift->position ?? 'anyone can claim' }}</p>
                                </div>
                                @if ($canEdit && ! $shift->isLocked())
                                    <button type="button" class="btn-ghost btn-sm" x-on:click="editShift({{ Js::from($shift->formPayload()) }})">Edit</button>
                                @elseif (! $canEdit && $shift->is_published && $shift->starts_at->isFuture())
                                    <form method="POST" action="{{ route('schedule.claim', $shift) }}">@csrf<button class="btn-secondary btn-sm">Claim</button></form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        <div class="card hidden overflow-hidden md:block">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[880px] table-fixed border-collapse text-sm">
                    <thead>
                        <tr class="bg-brand-50/70">
                            <th class="w-40 border-b sm:w-56 border-brand-100 px-4 py-3 text-left text-xs font-semibold tracking-wide text-brand-500 uppercase">Team member</th>
                            @foreach ($days as $day)
                                <th @class(['border-b border-l border-brand-100 px-2 py-3 text-center', 'bg-aqua-50' => $day->isToday(), 'bg-brand-100/70 text-brand-400' => \App\Models\Shift::isPastDay($day)]) @if (\App\Models\Shift::isPastDay($day)) title="Past day, locked" @endif>
                                    <span class="block text-xs font-semibold text-brand-500 uppercase">{{ $day->format('D') }}</span>
                                    <span class="font-display inline-flex items-center gap-1 text-lg font-semibold {{ $day->isToday() ? 'text-aqua-600' : (\App\Models\Shift::isPastDay($day) ? 'text-brand-400' : 'text-brand-900') }}">{{ $day->format('j') }}@if (\App\Models\Shift::isPastDay($day))<x-icon name="lock" class="size-3.5" />@endif</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Open shifts --}}
                        <tr class="bg-amber-50/40">
                            <td class="border-b border-brand-100 px-4 py-3"><span class="flex items-center gap-2 font-semibold text-amber-700"><x-icon name="inbox" class="size-4" /> Open shifts</span></td>
                            @foreach ($days as $day)
                                <td @class(['border-b border-l border-brand-100 p-1.5 align-top', 'bg-brand-100/50' => \App\Models\Shift::isPastDay($day)])>
                                    @foreach ($openShifts->get($day->toDateString(), collect()) as $shift)
                                        <div class="mb-1 rounded-lg border border-dashed border-amber-300 bg-white px-2 py-1.5 text-xs">
                                            <p class="font-semibold text-brand-900">{{ $shift->starts_at->format('g:i') }}–{{ $shift->ends_at->format('g:i A') }}</p>
                                            <p class="truncate text-brand-500">{{ $shift->position ?? 'Open shift' }}</p>
                                            @if ($canEdit && ! $shift->isLocked())
                                                <button class="mt-1 text-[11px] font-semibold text-aqua-600" x-on:click="editShift({{ Js::from($shift->formPayload()) }})">Edit</button>
                                            @elseif (! $canEdit && $shift->is_published && $shift->starts_at->isFuture())
                                                <form method="POST" action="{{ route('schedule.claim', $shift) }}">@csrf<button class="mt-1 text-[11px] font-semibold text-rust-600">Claim shift</button></form>
                                            @endif
                                        </div>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>

                        @forelse ($people as $person)
                            @php $canSchedule = $schedulable->contains($person->id); @endphp
                            @php $avail = $availability->get($person->id)?->keyBy('weekday'); @endphp
                            <tr class="group">
                                <td class="border-b border-brand-100 px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :user="$person" size="sm" />
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-brand-900">{{ $person->name }}</p>
                                            <p class="truncate text-xs text-brand-500">{{ $hoursByPerson->get($person->id, 0) }}h · {{ $person->job_title }}</p>
                                        </div>
                                    </div>
                                </td>
                                @foreach ($days as $day)
                                    @php
                                        $cellShifts = $grid->get($person->id.'|'.$day->toDateString(), collect());
                                        $isOff = $leave->first(fn ($l) => $l->user_id === $person->id && $day->betweenIncluded($l->start_date, $l->end_date));
                                        $unavailable = $avail?->get($day->dayOfWeek)?->is_available === false;
                                        $dayLocked = \App\Models\Shift::isPastDay($day);
                                        $canEditCell = $canSchedule && ! $dayLocked;
                                        $actual = $actuals->get($person->id.'|'.$day->toDateString());
                                    @endphp
                                    <td @class(['relative border-b border-l border-brand-100 p-1.5 align-top', 'bg-aqua-50/40' => $day->isToday(), 'bg-brand-100/50' => $dayLocked, 'bg-[repeating-linear-gradient(45deg,transparent,transparent_6px,#f1f7f8_6px,#f1f7f8_12px)]' => $unavailable && ! $isOff])>
                                        @if ($isOff)
                                            <div class="mb-1 rounded-lg bg-aqua-100 px-2 py-1 text-center text-[11px] font-semibold text-aqua-600">On leave</div>
                                        @endif
                                        @foreach ($cellShifts as $shift)
                                            @php $mine = $shift->user_id === auth()->id(); @endphp
                                            <button type="button"
                                                @class([
                                                    'shift',
                                                    'opacity-60 cursor-default' => $dayLocked,
                                                    'shift-draft' => ! $shift->is_published,
                                                    'shift-published' => $shift->is_published && ! $mine,
                                                    'shift-mine' => $shift->is_published && $mine,
                                                ])
                                                @if ($canEditCell)
                                                    x-on:click="editShift({{ Js::from($shift->formPayload()) }})"
                                                @elseif ($mine && $shift->starts_at->isFuture())
                                                    x-on:click="$dispatch('request-shift-change', {{ Js::from($shift->requestPayload()) }})"
                                                @endif>
                                                <span class="block font-semibold">{{ $shift->starts_at->format('g:i') }}–{{ $shift->ends_at->format('g:i A') }}</span>
                                                <span class="block truncate text-brand-500">{{ $shift->position ?? $shift->paidHours().'h' }}</span>
                                            </button>
                                        @endforeach
                                        @if ($actual?->clock_in_at)
                                            @php $canFix = auth()->user()->canManage($person) && $actual->isEditable(); @endphp
                                            <div @class(['mb-1 rounded-lg px-2 py-1 text-[11px] leading-tight', 'bg-emerald-50 text-emerald-800' => $actual->isOpen(), 'bg-brand-50 text-brand-700' => ! $actual->isOpen()]) title="Actual clock times">
                                                <p class="flex items-center gap-1.5 font-semibold">
                                                    <span @class(['size-1.5 shrink-0 rounded-full', 'animate-pulse bg-emerald-500' => $actual->isOpen() && ! $actual->isOnBreak(), 'bg-amber-500' => $actual->isOnBreak(), 'bg-brand-400' => ! $actual->isOpen()])></span>
                                                    <span @if ($actual->is_late) class="text-rust-600" title="{{ $actual->lateLabel() }}" @endif>In {{ $actual->clock_in_at->format('g:i A') }}</span>
                                                </p>
                                                <p class="mt-0.5 flex items-center gap-1 pl-3">
                                                    <span class="flex-1">{{ $actual->clock_out_at ? 'Out '.$actual->clock_out_at->format('g:i A') : ($actual->isOnBreak() ? 'On break' : 'Working') }}</span>
                                                    @if ($canFix)
                                                        <x-attendance-manage :person="$person" :record="$actual" class="font-semibold text-aqua-600 hover:underline" aria-label="Edit {{ $person->name }}'s times on {{ $day->format('D j M') }}">Edit</x-attendance-manage>
                                                    @endif
                                                </p>
                                            </div>
                                        @elseif ($actual?->status)
                                            <div class="mb-1 rounded-lg bg-rust-50 px-2 py-1 text-center text-[11px] font-semibold text-rust-600">{{ $actual->markedStatusLabel() }}</div>
                                        @endif
                                        @if ($canEditCell && ! $isOff)
                                            <button type="button" aria-label="Add shift for {{ $person->name }} on {{ $day->format('D j M') }}" class="flex w-full items-center justify-center rounded-lg py-1 text-brand-300 opacity-0 transition group-hover:opacity-100 focus:opacity-100 hover:bg-brand-50 hover:text-brand-600" x-on:click="newShift({{ $person->id }}, '{{ $day->toDateString() }}')"><x-icon name="plus" class="size-4" /></button>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="8"><x-empty icon="users" title="No team members to schedule" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mt-4 hidden flex-wrap gap-4 text-xs text-brand-500 md:flex">
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm border-l-[3px] border-brand-700 bg-brand-50"></span> Published</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm border-l-[3px] border-rust-500 bg-rust-50"></span> Your shift</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded border border-dashed border-brand-400"></span> Draft</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded bg-aqua-100"></span> On leave</span>
            <span class="flex items-center gap-1.5"><x-icon name="lock" class="size-3.5" /> Past day, locked</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded bg-[repeating-linear-gradient(45deg,#fff,#fff_2px,#c6dde0_2px,#c6dde0_4px)]"></span> Unavailable</span>
        </div>

        @if ($canEdit)
            <x-modal name="shift" title="Shift">
                <form method="POST" :action="form.id ? '{{ url('schedule/shifts') }}/' + form.id : '{{ route('schedule.store') }}'" class="space-y-4">
                    @csrf
                    <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
                    <div>
                        <label class="label">Employee</label>
                        <select name="user_id" class="input" x-model="form.user_id">
                            <option value="">Open shift (anyone can claim)</option>
                            @foreach ($people->whereIn('id', $schedulable) as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="label">Date</label><input type="date" name="date" class="input" x-model="form.date" min="{{ today()->toDateString() }}" required></div>
                        <div><label class="label">Start</label><input type="time" name="start_time" class="input" x-model="form.start_time" required></div>
                        <div><label class="label">End</label><input type="time" name="end_time" class="input" x-model="form.end_time" required></div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="label">Break (min)</label><input type="number" name="break_minutes" min="0" max="240" class="input" x-model="form.break_minutes" required></div>
                        <div><label class="label">Position</label><input type="text" name="position" class="input" x-model="form.position" placeholder="e.g. Support"></div>
                        <div><label class="label">Location</label><input type="text" name="location" class="input" x-model="form.location" placeholder="Office"></div>
                    </div>
                    <div><label class="label">Notes</label><textarea name="notes" rows="2" class="input" x-model="form.notes"></textarea></div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm text-brand-700" x-show="! form.is_published">
                            <input type="checkbox" name="publish" value="1" x-model="form.publish" class="rounded border-brand-300 text-rust-500">
                            Publish now and notify the employee
                        </label>
                        <span class="text-sm text-brand-500" x-show="form.is_published">Published: the employee is notified of changes.</span>
                        <button class="btn-primary" x-text="form.publish || form.is_published ? (form.id ? 'Save shift' : 'Add and publish') : 'Save as draft'"></button>
                    </div>
                </form>
                <template x-if="form.id">
                    <form method="POST" :action="'{{ url('schedule/shifts') }}/' + form.id" class="mt-4 border-t border-brand-100 pt-4" onsubmit="return confirm('Delete this shift?')">
                        @csrf <input type="hidden" name="_method" value="DELETE">
                        <button class="btn-danger btn-sm"><x-icon name="trash" class="size-4" /> Delete</button>
                    </form>
                </template>
            </x-modal>
        @endif

        @include('partials.shift-request-modal')
    </div>
    @if (auth()->user()->isManager())
        @include('partials.attendance-modal')
    @endif
</x-layouts.app>
