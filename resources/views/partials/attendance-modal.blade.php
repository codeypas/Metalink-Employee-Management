{{--
    The one "Manage attendance" window, opened by <x-attendance-manage>. Include it once per page.
    Start a shift and set a status: today only. End a shift and edit times: the last 7 days.
--}}
@php
    use App\Models\AttendanceDay;
    $now = now()->format('H:i');
@endphp
<div x-data="{
        att: {},
        base: {{ Js::from(url('team-attendance')) }},
        url(action) { return `${this.base}/${this.att.person}/${action}`; },
    }" x-on:manage-attendance.window="att = $event.detail; $dispatch('open-modal', 'attendance')">
    <x-modal name="attendance" title="Manage attendance">
        <p class="mb-4 text-sm text-brand-600">
            <span class="font-semibold text-brand-900" x-text="att.name"></span> · <span x-text="att.dateLabel"></span>.
            The employee is notified of every change.
        </p>

        <template x-if="! att.editable">
            <p class="rounded-lg bg-brand-50 px-3 py-2.5 text-sm text-brand-600"><x-icon name="lock" class="mr-1 inline size-4" /> This day is more than {{ AttendanceDay::EDITABLE_DAYS }} days ago, so it is locked and can no longer be changed.</p>
        </template>

        <template x-if="att.editable">
            <div class="space-y-5">
                {{-- Start a missed shift (today) --}}
                <template x-if="att.isToday && ! att.clockedIn">
                    <form method="POST" :action="url('clock-in')" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        @csrf
                        <div><label class="label" for="att-in-time">Shift started at</label><input id="att-in-time" type="time" name="time" value="{{ $now }}" max="{{ $now }}" class="input" required></div>
                        <div><label class="label" for="att-mode">Where</label><select id="att-mode" name="work_mode" class="input"><option value="office">In office</option><option value="remote">Remote</option></select></div>
                        <button class="btn-primary"><x-icon name="play" class="size-4" /> Start shift</button>
                    </form>
                </template>

                {{-- On shift now: break and end shift --}}
                <template x-if="att.state === 'working' || att.state === 'break'">
                    <div class="space-y-3">
                        <p class="flex items-center gap-2 text-sm text-brand-700">
                            <span class="size-2 animate-pulse rounded-full" :class="att.state === 'break' ? 'bg-amber-500' : 'bg-emerald-500'"></span>
                            <span><span x-text="att.state === 'break' ? 'On a break. Shift started' : 'On shift since'"></span> <strong x-text="att.startedAt"></strong></span>
                        </p>
                        <form method="POST" :action="att.state === 'break' ? url('break/end') : url('break/start')">
                            @csrf
                            <button class="btn-secondary w-full"><x-icon name="pause" class="size-4" /> <span x-text="att.state === 'break' ? 'End break now' : 'Start break now'"></span></button>
                        </form>
                        <form method="POST" :action="url('clock-out')" class="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                            @csrf
                            <div>
                                <label class="label" for="att-out-time">Shift ended at</label>
                                <input id="att-out-time" type="time" name="time" :value="att.isToday ? '{{ $now }}' : ''" class="input" required>
                                <p class="mt-1 text-xs text-brand-500" x-show="! att.isToday">On the day the shift started. An earlier time than the start means the next morning.</p>
                            </div>
                            <button class="btn-primary"><x-icon name="x" class="size-4" /> End shift</button>
                        </form>
                    </div>
                </template>

                {{-- Statuses (today, when not on shift) --}}
                <template x-if="att.isToday && att.state !== 'working' && att.state !== 'break'">
                    <div>
                        <p class="label">Set a status for today</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach (AttendanceDay::STATUSES as $value => $label)
                                <form method="POST" :action="url('status')" @if ($value === 'no_show') x-show="! att.clockedIn" @endif>
                                    @csrf
                                    <button name="status" value="{{ $value }}" class="btn-secondary btn-sm">{{ $label }}</button>
                                </form>
                            @endforeach
                            <form method="POST" :action="url('status')" x-show="att.hasStatus">
                                @csrf
                                <button class="btn-ghost btn-sm">Clear status</button>
                            </form>
                        </div>
                    </div>
                </template>

                {{-- Edit times (last 7 days) --}}
                <details class="rounded-xl border border-brand-100" :open="! att.isToday">
                    <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-brand-800">Edit times</summary>
                    <form method="POST" :action="url('edit')" class="grid gap-3 border-t border-brand-100 p-4 sm:grid-cols-2">
                        @csrf
                        <div class="sm:col-span-2">
                            <label class="label" for="att-edit-date">Day</label>
                            <input id="att-edit-date" type="date" name="date" :value="att.date" min="{{ today()->subDays(AttendanceDay::EDITABLE_DAYS - 1)->toDateString() }}" max="{{ today()->toDateString() }}" class="input" required>
                        </div>
                        <div><label class="label" for="att-edit-in">Clock in</label><input id="att-edit-in" type="time" name="clock_in" :value="att.clockIn" class="input" required></div>
                        <div><label class="label" for="att-edit-out">Clock out</label><input id="att-edit-out" type="time" name="clock_out" :value="att.clockOut" class="input"><p class="mt-1 text-xs text-brand-500">Leave empty if still working.</p></div>
                        <div><label class="label" for="att-edit-break">Break (minutes)</label><input id="att-edit-break" type="number" name="break_minutes" min="0" max="600" :value="att.breakMinutes" class="input" required></div>
                        <div class="flex items-end"><button class="btn-primary w-full">Save times</button></div>
                        <p class="text-xs text-brand-500 sm:col-span-2">Only the last {{ AttendanceDay::EDITABLE_DAYS }} days can be changed. After that, days are locked for everyone.</p>
                    </form>
                </details>
            </div>
        </template>
    </x-modal>
</div>
