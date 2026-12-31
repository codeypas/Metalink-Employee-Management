<x-layouts.app title="Schedule">
    <div x-data="{
            form: { id: null, user_id: '', date: '', start_time: '09:00', end_time: '18:00', break_minutes: 60, position: '', location: '', notes: '' },
            swap: { id: null, label: '' },
            newShift(userId, date) { this.form = { id: null, user_id: userId ?? '', date: date, start_time: '09:00', end_time: '18:00', break_minutes: 60, position: '', location: '', notes: '' }; $dispatch('open-modal', 'shift'); },
            editShift(shift) { this.form = shift; $dispatch('open-modal', 'shift'); },
            askSwap(id, label) { this.swap = { id, label }; $dispatch('open-modal', 'swap'); },
         }">
        <x-page-header title="Schedule" :subtitle="'Week of '.$weekStart->format('F j, Y')">
            <a href="{{ route('schedule.availability') }}" class="btn-ghost"><x-icon name="calendar" class="size-4" /> My availability</a>
            @if ($canEdit)
                <form method="POST" action="{{ route('schedule.copy') }}">@csrf<input type="hidden" name="week" value="{{ $weekStart->toDateString() }}"><button class="btn-secondary"><x-icon name="swap" class="size-4" /> Copy last week</button></form>
                <button class="btn-secondary" x-on:click="newShift(null, '{{ $weekStart->toDateString() }}')"><x-icon name="plus" class="size-4" /> Add shift</button>
                <form method="POST" action="{{ route('schedule.publish') }}">@csrf<input type="hidden" name="week" value="{{ $weekStart->toDateString() }}"><button class="btn-primary" @disabled(! $totals['drafts'])><x-icon name="megaphone" class="size-4" /> Publish {{ $totals['drafts'] ? "({$totals['drafts']})" : '' }}</button></form>
            @endif
        </x-page-header>

        <div class="mb-5 flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-1 rounded-xl border border-brand-100 bg-white p-1">
                <a href="{{ route('schedule.index', ['week' => $weekStart->subWeek()->toDateString(), 'department' => $departmentId]) }}" class="btn-ghost btn-sm"><x-icon name="chevron-left" class="size-4" /></a>
                <a href="{{ route('schedule.index', ['department' => $departmentId]) }}" class="btn-ghost btn-sm">This week</a>
                <a href="{{ route('schedule.index', ['week' => $weekStart->addWeek()->toDateString(), 'department' => $departmentId]) }}" class="btn-ghost btn-sm"><x-icon name="chevron-right" class="size-4" /></a>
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
                    <x-badge tone="aqua">Labour cost {{ \App\Models\Setting::get('currency') }} {{ number_format($totals['cost'], 2) }}</x-badge>
                    @if ($totals['open'])<x-badge tone="amber">{{ $totals['open'] }} open shift(s)</x-badge>@endif
                </div>
            @endif
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[960px] border-collapse text-sm">
                    <thead>
                        <tr class="bg-brand-50/70">
                            <th class="w-56 border-b border-brand-100 px-4 py-3 text-left text-xs font-semibold tracking-wide text-brand-500 uppercase">Team member</th>
                            @foreach ($days as $day)
                                <th @class(['border-b border-l border-brand-100 px-2 py-3 text-center', 'bg-aqua-50' => $day->isToday()])>
                                    <span class="block text-xs font-semibold text-brand-500 uppercase">{{ $day->format('D') }}</span>
                                    <span class="font-display text-lg font-semibold {{ $day->isToday() ? 'text-aqua-600' : 'text-brand-900' }}">{{ $day->format('j') }}</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Open shifts --}}
                        <tr class="bg-amber-50/40">
                            <td class="border-b border-brand-100 px-4 py-3"><span class="flex items-center gap-2 font-semibold text-amber-700"><x-icon name="inbox" class="size-4" /> Open shifts</span></td>
                            @foreach ($days as $day)
                                <td class="border-b border-l border-brand-100 p-1.5 align-top">
                                    @foreach ($openShifts->get($day->toDateString(), collect()) as $shift)
                                        <div class="mb-1 rounded-lg border border-dashed border-amber-300 bg-white px-2 py-1.5 text-xs">
                                            <p class="font-semibold text-brand-900">{{ $shift->starts_at->format('g:i') }}–{{ $shift->ends_at->format('g:i A') }}</p>
                                            <p class="truncate text-brand-500">{{ $shift->position ?? 'Open shift' }}</p>
                                            @if ($canEdit)
                                                <button class="mt-1 text-[11px] font-semibold text-aqua-600" x-on:click="editShift({{ Js::from(['id' => $shift->id, 'user_id' => '', 'date' => $shift->starts_at->toDateString(), 'start_time' => $shift->starts_at->format('H:i'), 'end_time' => $shift->ends_at->format('H:i'), 'break_minutes' => $shift->break_minutes, 'position' => $shift->position, 'location' => $shift->location, 'notes' => $shift->notes]) }})">Edit</button>
                                            @elseif ($shift->is_published)
                                                <form method="POST" action="{{ route('schedule.claim', $shift) }}">@csrf<button class="mt-1 text-[11px] font-semibold text-rust-600">Claim shift</button></form>
                                            @endif
                                        </div>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>

                        @forelse ($people as $person)
                            @php $avail = $availability->get($person->id)?->keyBy('weekday'); @endphp
                            <tr class="group">
                                <td class="border-b border-brand-100 px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :user="$person" size="sm" />
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-brand-900">{{ $person->name }}</p>
                                            <p class="truncate text-xs text-brand-500">{{ $person->job_title }}</p>
                                        </div>
                                    </div>
                                </td>
                                @foreach ($days as $day)
                                    @php
                                        $cellShifts = $grid->get($person->id.'|'.$day->toDateString(), collect());
                                        $isOff = $leave->first(fn ($l) => $l->user_id === $person->id && $day->betweenIncluded($l->start_date, $l->end_date));
                                        $unavailable = $avail?->get($day->dayOfWeek)?->is_available === false;
                                    @endphp
                                    <td @class(['relative border-b border-l border-brand-100 p-1.5 align-top', 'bg-aqua-50/40' => $day->isToday(), 'bg-[repeating-linear-gradient(45deg,transparent,transparent_6px,#f1f7f8_6px,#f1f7f8_12px)]' => $unavailable && ! $isOff])>
                                        @if ($isOff)
                                            <div class="mb-1 rounded-lg bg-aqua-100 px-2 py-1 text-center text-[11px] font-semibold text-aqua-600">On leave</div>
                                        @endif
                                        @foreach ($cellShifts as $shift)
                                            @php $mine = $shift->user_id === auth()->id(); @endphp
                                            <button type="button"
                                                @class([
                                                    'mb-1 block w-full rounded-lg px-2 py-1.5 text-left text-xs transition',
                                                    'border border-dashed border-brand-300 bg-white text-brand-700 hover:border-brand-500' => ! $shift->is_published,
                                                    'bg-brand-800 text-white hover:bg-brand-700' => $shift->is_published && ! $mine,
                                                    'bg-rust-500 text-white hover:bg-rust-600' => $shift->is_published && $mine,
                                                ])
                                                @if ($canEdit)
                                                    x-on:click="editShift({{ Js::from(['id' => $shift->id, 'user_id' => $shift->user_id, 'date' => $shift->starts_at->toDateString(), 'start_time' => $shift->starts_at->format('H:i'), 'end_time' => $shift->ends_at->format('H:i'), 'break_minutes' => $shift->break_minutes, 'position' => $shift->position, 'location' => $shift->location, 'notes' => $shift->notes]) }})"
                                                @elseif ($mine)
                                                    x-on:click="askSwap({{ $shift->id }}, '{{ $shift->starts_at->format('D M j, g:i A') }}')"
                                                @endif>
                                                <span class="block font-semibold">{{ $shift->starts_at->format('g:i') }}–{{ $shift->ends_at->format('g:i A') }}</span>
                                                <span class="block truncate opacity-80">{{ $shift->position ?? $shift->paidHours().'h' }}@if (! $shift->is_published) · draft @endif</span>
                                            </button>
                                        @endforeach
                                        @if ($canEdit && ! $isOff)
                                            <button type="button" class="flex w-full items-center justify-center rounded-lg py-1 text-brand-300 opacity-0 transition group-hover:opacity-100 hover:bg-brand-50 hover:text-brand-600" x-on:click="newShift({{ $person->id }}, '{{ $day->toDateString() }}')"><x-icon name="plus" class="size-4" /></button>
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

        <div class="mt-4 flex flex-wrap gap-4 text-xs text-brand-500">
            <span class="flex items-center gap-1.5"><span class="size-3 rounded bg-brand-800"></span> Published</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded bg-rust-500"></span> Your shift</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded border border-dashed border-brand-400"></span> Draft</span>
            <span class="flex items-center gap-1.5"><span class="size-3 rounded bg-aqua-100"></span> On leave</span>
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
                            @foreach ($people as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="label">Date</label><input type="date" name="date" class="input" x-model="form.date" required></div>
                        <div><label class="label">Start</label><input type="time" name="start_time" class="input" x-model="form.start_time" required></div>
                        <div><label class="label">End</label><input type="time" name="end_time" class="input" x-model="form.end_time" required></div>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div><label class="label">Break (min)</label><input type="number" name="break_minutes" min="0" max="240" class="input" x-model="form.break_minutes" required></div>
                        <div><label class="label">Position</label><input type="text" name="position" class="input" x-model="form.position" placeholder="e.g. Support"></div>
                        <div><label class="label">Location</label><input type="text" name="location" class="input" x-model="form.location" placeholder="Office"></div>
                    </div>
                    <div><label class="label">Notes</label><textarea name="notes" rows="2" class="input" x-model="form.notes"></textarea></div>
                    <div class="flex items-center justify-between gap-2">
                        <span></span>
                        <button class="btn-primary" x-text="form.id ? 'Save shift' : 'Add shift'"></button>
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

        <x-modal name="swap" title="Swap or give away shift">
            <form method="POST" :action="'{{ url('schedule/shifts') }}/' + swap.id + '/swap'" class="space-y-4">
                @csrf
                <p class="text-sm text-brand-600">Shift: <span class="font-semibold text-brand-900" x-text="swap.label"></span></p>
                <x-select label="Swap with" name="target_user_id" :options="$colleagues" placeholder="Nobody: give it away (becomes an open shift)" />
                <x-textarea label="Reason" name="reason" rows="2" />
                <div class="flex justify-end"><button class="btn-primary">Send for approval</button></div>
            </form>
        </x-modal>
    </div>
</x-layouts.app>
