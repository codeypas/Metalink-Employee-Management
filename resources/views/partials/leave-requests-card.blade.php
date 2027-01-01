{{-- Time off requests waiting for the manager, with the decision. Used on Home and Approvals. --}}
<div class="card">
    <div class="card-header">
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
                        <p class="text-sm text-brand-700"><span class="font-medium" style="color: {{ $leave->leaveType->color }}">{{ $leave->leaveType->name }}</span> · {{ $leave->start_date->format('D, M j') }}@if (! $leave->start_date->eq($leave->end_date)) to {{ $leave->end_date->format('D, M j') }}@endif · <span class="font-semibold">{{ Number::format($leave->days, maxPrecision: 1) }} day(s)</span></p>
                        @if ($leave->reason)<p class="mt-1 text-sm text-brand-600">“{{ $leave->reason }}”</p>@endif
                        <div class="mt-2 flex flex-wrap gap-2">
                            @if ($balances[$leave->id] !== null)<x-badge tone="aqua">Balance after: {{ Number::format($balances[$leave->id] - $leave->days, maxPrecision: 1) }} days</x-badge>@endif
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
