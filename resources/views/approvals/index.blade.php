<x-layouts.app title="Approvals">
    <x-page-header title="Approvals" subtitle="Everything waiting for your decision, in one place." />

    <div class="space-y-6">
        <div class="card">
            <div class="flex items-center justify-between border-b border-brand-100 px-5 py-4">
                <h3 class="card-title">Time off requests</h3>
                <x-badge :tone="$leaveRequests->count() ? 'rust' : 'gray'">{{ $leaveRequests->count() }} pending</x-badge>
            </div>
            <div class="divide-y divide-brand-50">
                @forelse ($leaveRequests as $leave)
                    <div class="flex flex-col gap-4 px-5 py-4 lg:flex-row lg:items-center">
                        <div class="flex min-w-0 flex-1 items-start gap-3">
                            <x-avatar :user="$leave->user" />
                            <div class="min-w-0">
                                <p class="font-semibold text-brand-900">{{ $leave->user->name }} <span class="font-normal text-brand-500">· {{ $leave->user->department?->name }}</span></p>
                                <p class="text-sm text-brand-700"><span class="font-medium" style="color: {{ $leave->leaveType->color }}">{{ $leave->leaveType->name }}</span> · {{ $leave->start_date->format('D, M j') }}@if (! $leave->start_date->eq($leave->end_date)) to {{ $leave->end_date->format('D, M j') }}@endif · <span class="font-semibold">{{ rtrim(rtrim(number_format($leave->days, 1), '0'), '.') }} day(s)</span></p>
                                @if ($leave->reason)<p class="mt-1 text-sm text-brand-600">“{{ $leave->reason }}”</p>@endif
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @if ($balances[$leave->id] !== null)<x-badge tone="aqua">Balance after: {{ rtrim(rtrim(number_format($balances[$leave->id] - $leave->days, 1), '0'), '.') }} days</x-badge>@endif
                                    @if ($overlaps[$leave->id]->isNotEmpty())<x-badge tone="amber">Also off: {{ $overlaps[$leave->id]->implode(', ') }}</x-badge>@else<x-badge tone="green">No team overlap</x-badge>@endif
                                    @if ($leave->attachment_path)<a href="{{ route('leave.attachment', $leave) }}" class="badge bg-brand-100 text-brand-700 hover:bg-brand-200"><x-icon name="clip" class="size-3" /> Attachment</a>@endif
                                </div>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('approvals.leave', $leave) }}" class="flex flex-wrap items-center gap-2 lg:w-96" x-data="{ note: '' }">
                            @csrf
                            <input type="text" name="note" x-model="note" class="input flex-1" placeholder="Note (optional)">
                            <button name="decision" value="reject" class="btn-danger btn-sm"><x-icon name="x" class="size-4" /> Reject</button>
                            <button name="decision" value="approve" class="btn-primary btn-sm"><x-icon name="check" class="size-4" /> Approve</button>
                        </form>
                    </div>
                @empty
                    <x-empty icon="check" title="No time off requests waiting" />
                @endforelse
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <div class="card">
                <div class="flex items-center justify-between border-b border-brand-100 px-5 py-4">
                    <h3 class="card-title">Timecard corrections</h3>
                    <x-badge :tone="$corrections->count() ? 'rust' : 'gray'">{{ $corrections->count() }}</x-badge>
                </div>
                <div class="divide-y divide-brand-50">
                    @forelse ($corrections as $correction)
                        <div class="px-5 py-4">
                            <div class="flex items-start gap-3">
                                <x-avatar :user="$correction->user" size="sm" />
                                <div class="min-w-0 flex-1 text-sm">
                                    <p class="font-semibold text-brand-900">{{ $correction->user->name }} · {{ $correction->work_date->format('D, M j') }}</p>
                                    <p class="text-brand-600">
                                        Recorded: {{ $correction->attendanceDay?->clock_in_at?->format('g:i A') ?? '—' }} to {{ $correction->attendanceDay?->clock_out_at?->format('g:i A') ?? '—' }}<br>
                                        Requested: <span class="font-semibold text-brand-900">{{ $correction->requested_clock_in ? substr($correction->requested_clock_in, 0, 5) : 'unchanged' }} to {{ $correction->requested_clock_out ? substr($correction->requested_clock_out, 0, 5) : 'unchanged' }}</span>@if ($correction->requested_break_minutes !== null), break {{ $correction->requested_break_minutes }} min @endif
                                    </p>
                                    <p class="mt-1 text-brand-500">“{{ $correction->reason }}”</p>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('approvals.correction', $correction) }}" class="mt-3 flex justify-end gap-2">
                                @csrf
                                <button name="decision" value="reject" class="btn-danger btn-sm">Reject</button>
                                <button name="decision" value="approve" class="btn-primary btn-sm">Approve and apply</button>
                            </form>
                        </div>
                    @empty
                        <x-empty icon="clock" title="No corrections waiting" />
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="flex items-center justify-between border-b border-brand-100 px-5 py-4">
                    <h3 class="card-title">Shift swaps and claims</h3>
                    <x-badge :tone="$swaps->count() ? 'rust' : 'gray'">{{ $swaps->count() }}</x-badge>
                </div>
                <div class="divide-y divide-brand-50">
                    @forelse ($swaps as $swap)
                        <div class="flex items-center gap-3 px-5 py-4">
                            <x-avatar :user="$swap->requester" size="sm" />
                            <div class="min-w-0 flex-1 text-sm">
                                <p class="font-semibold text-brand-900">{{ $swap->requester->name }} <x-badge>{{ ucfirst($swap->type) }}</x-badge></p>
                                <p class="text-brand-600">{{ $swap->shift->starts_at->format('D, M j · g:i A') }} to {{ $swap->shift->ends_at->format('g:i A') }}</p>
                                @if ($swap->targetUser)<p class="text-brand-500">Swap with {{ $swap->targetUser->name }}</p>@elseif ($swap->type === 'drop')<p class="text-brand-500">Becomes an open shift</p>@endif
                            </div>
                            <form method="POST" action="{{ route('approvals.swap', $swap) }}" class="flex gap-2">
                                @csrf
                                <button name="decision" value="reject" class="btn-danger btn-sm"><x-icon name="x" class="size-4" /></button>
                                <button name="decision" value="approve" class="btn-primary btn-sm"><x-icon name="check" class="size-4" /></button>
                            </form>
                        </div>
                    @empty
                        <x-empty icon="swap" title="No shift requests waiting" />
                    @endforelse
                </div>
            </div>
        </div>

        @if ($recent->isNotEmpty())
            <div class="card">
                <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Recently decided</h3></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th>Status</th><th>Decided</th></tr></thead>
                        <tbody>
                            @foreach ($recent as $leave)
                                <tr><td>{{ $leave->user->name }}</td><td>{{ $leave->leaveType->name }}</td><td>{{ $leave->start_date->format('M j') }} – {{ $leave->end_date->format('M j') }}</td><td><x-status :value="$leave->status" /></td><td class="text-brand-500">{{ $leave->decided_at?->diffForHumans() }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>
