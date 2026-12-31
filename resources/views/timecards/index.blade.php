<x-layouts.app title="Timecards">
    <x-page-header title="Timecards" subtitle="Review hours, approve timecards and export for payroll.">
        <a href="{{ route('timecards.export', request()->query()) }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Payroll export (CSV)</a>
    </x-page-header>

    <form method="GET" class="card card-body mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <x-input label="From" name="from" type="date" :value="$from->toDateString()" />
        <x-input label="To" name="to" type="date" :value="$to->toDateString()" />
        @if ($departments->isNotEmpty())
            <x-select label="Department" name="department" :options="$departments" :selected="request('department')" placeholder="All" />
        @endif
        <x-select label="Employee" name="user" :options="$people" :selected="request('user')" placeholder="Everyone" />
        <x-select label="Status" name="status" :options="['pending' => 'Pending', 'approved' => 'Approved']" :selected="request('status')" placeholder="Any" />
        <div class="flex items-end"><button class="btn-teal w-full">Apply filters</button></div>
    </form>

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
        <x-stat label="Timecards" :value="$totals->days ?? 0" icon="calendar" />
        <x-stat label="Hours" :value="round(($totals->worked ?? 0) / 3600, 1)" icon="clock" tone="aqua" />
        <x-stat label="Late arrivals" :value="$totals->late ?? 0" icon="warning" tone="rust" />
        <x-stat label="Break overruns" :value="$totals->overruns ?? 0" icon="pause" tone="amber" />
        <x-stat label="Awaiting approval" :value="$totals->pending ?? 0" icon="shield" tone="green" />
    </div>

    <form method="POST" action="{{ route('timecards.approve') }}" class="card" x-data="{ selected: [] }">
        @csrf
        <div class="card-header">
            <h3 class="card-title">{{ $from->format('M j') }} – {{ $to->format('M j, Y') }}</h3>
            <button class="btn-primary btn-sm" :disabled="selected.length === 0"><x-icon name="check" class="size-4" /> Approve <span x-text="selected.length ? `(${selected.length})` : ''"></span></button>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th class="w-10"><input type="checkbox" class="rounded border-brand-300" x-on:change="selected = $event.target.checked ? [...document.querySelectorAll('[data-card]')].map(e => e.value) : []"></th><th>Employee</th><th>Date</th><th>In</th><th>Out</th><th>Break</th><th>Worked</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            <td>@if ($record->clock_out_at && $record->approval_status === 'pending')<input type="checkbox" name="ids[]" value="{{ $record->id }}" data-card x-model="selected" class="rounded border-brand-300 text-rust-500">@endif</td>
                            <td><span class="flex items-center gap-2"><x-avatar :user="$record->user" size="xs" />{{ $record->user->name }}</span></td>
                            <td>{{ $record->work_date->format('D, M j') }}</td>
                            <td class="tabular-nums">{{ $record->clock_in_at?->format('g:i A') ?? '—' }} @if ($record->is_late)<x-badge tone="rust">{{ $record->lateLabel() }}</x-badge>@endif @if ($record->status)<x-badge tone="amber">{{ $record->markedStatusLabel() }}</x-badge>@endif</td>
                            <td class="tabular-nums">{{ $record->clock_out_at?->format('g:i A') ?? 'Working' }} @if ($record->auto_closed)<x-badge tone="amber">Auto</x-badge>@endif</td>
                            <td class="tabular-nums @if ($record->break_seconds > $allowance) font-semibold text-rust-600 @endif">{{ \App\Support\Duration::hm($record->break_seconds) }}</td>
                            <td class="font-semibold tabular-nums">{{ \App\Support\Duration::hm($record->worked_seconds) }}</td>
                            <td><x-status :value="$record->approval_status" />@if ($record->approver)<p class="text-[11px] text-brand-400">by {{ $record->approver->name }}</p>@endif</td>
                            <td class="text-right">
                                @if ($record->isEditable() && auth()->user()->canManage($record->user))
                                    <x-attendance-manage :person="$record->user" :record="$record">Edit</x-attendance-manage>
                                @else
                                    <span title="Locked after {{ \App\Models\AttendanceDay::EDITABLE_DAYS }} days"><x-icon name="lock" class="inline size-4 text-brand-300" /><span class="sr-only">Locked</span></span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-empty icon="shield" title="No timecards in this range" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $records->links() }}</div>
    </form>

    @include('partials.attendance-modal')
</x-layouts.app>
