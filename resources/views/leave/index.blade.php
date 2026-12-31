<x-layouts.app title="Time off">
    <x-page-header title="Time off" subtitle="Your balances, requests and the company holiday calendar.">
        <a href="{{ route('leave.calendar') }}" class="btn-secondary"><x-icon name="calendar" class="size-4" /> Team calendar</a>
        <a href="{{ route('leave.create') }}" class="btn-primary"><x-icon name="plus" class="size-4" /> Request time off</a>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($balances as $balance)
            <div class="card card-body">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-brand-700">{{ $balance->leaveType->name }}</p>
                    <span class="size-3 rounded-full" style="background: {{ $balance->leaveType->color }}"></span>
                </div>
                <p class="font-display mt-2 text-3xl font-semibold text-brand-900">{{ rtrim(rtrim(number_format($balance->remaining(), 1), '0'), '.') }} <span class="text-sm font-normal text-brand-500">days left</span></p>
                <x-progress :value="$balance->allocated ? $balance->remaining() / $balance->allocated * 100 : 0" class="mt-3" />
                <p class="mt-2 text-xs text-brand-500">{{ rtrim(rtrim(number_format($balance->used, 1), '0'), '.') }} used of {{ rtrim(rtrim(number_format($balance->allocated, 1), '0'), '.') }} in {{ $balance->year }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">My requests</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Status</th><th>Decided by</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($requests as $request)
                            <tr>
                                <td><span class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $request->leaveType->color }}"></span>{{ $request->leaveType->name }}</span></td>
                                <td>{{ $request->start_date->format('M j') }}@if (! $request->start_date->eq($request->end_date)) – {{ $request->end_date->format('M j, Y') }}@else, {{ $request->start_date->format('Y') }}@endif @if ($request->half_day)<x-badge>{{ $request->half_day === 'first_half' ? 'AM' : 'PM' }}</x-badge>@endif</td>
                                <td class="font-semibold">{{ rtrim(rtrim(number_format($request->days, 1), '0'), '.') }}</td>
                                <td><x-status :value="$request->status" />@if ($request->decision_note)<p class="mt-1 max-w-48 truncate text-xs text-brand-500" title="{{ $request->decision_note }}">{{ $request->decision_note }}</p>@endif</td>
                                <td class="text-brand-600">{{ $request->approver?->name ?? '—' }}</td>
                                <td class="text-right">
                                    @if ($request->status === 'pending' || ($request->status === 'approved' && $request->start_date->isFuture()))
                                        <form method="POST" action="{{ route('leave.cancel', $request) }}" onsubmit="return confirm('Cancel this request?')">@csrf<button class="btn-danger btn-sm">Cancel</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty icon="briefcase" title="No requests yet">When you need time off, request it here. Your manager is notified right away.</x-empty></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3">{{ $requests->links() }}</div>
        </div>

        <div class="card card-body">
            <h3 class="card-title mb-3">Holidays {{ now()->year }}</h3>
            @forelse ($holidays as $holiday)
                <div @class(['flex items-center justify-between border-b border-brand-50 py-2.5 text-sm last:border-0', 'opacity-50' => $holiday->date->isPast()])>
                    <div><p class="font-medium text-brand-900">{{ $holiday->name }}</p>@if ($holiday->is_optional)<p class="text-xs text-brand-500">Optional</p>@endif</div>
                    <span class="text-brand-600">{{ $holiday->date->format('D, M j') }}</span>
                </div>
            @empty
                <p class="text-sm text-brand-500">No holidays added yet.</p>
            @endforelse
        </div>
    </div>
</x-layouts.app>
