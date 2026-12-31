<div class="card card-body">
    <div class="mb-4 flex items-center justify-between">
        <h3 class="card-title">Time off balance</h3>
        <a href="{{ route('leave.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">History</a>
    </div>
    <div class="space-y-3">
        @forelse ($balances as $balance)
            <div>
                <div class="flex items-center justify-between text-sm">
                    <span class="flex items-center gap-2 text-brand-700"><span class="size-2.5 rounded-full" style="background: {{ $balance->leaveType->color }}"></span>{{ $balance->leaveType->name }}</span>
                    <span class="font-semibold text-brand-900">{{ rtrim(rtrim(number_format($balance->remaining(), 1), '0'), '.') }} <span class="text-xs font-normal text-brand-500">/ {{ rtrim(rtrim(number_format($balance->allocated, 1), '0'), '.') }} days</span></span>
                </div>
                <x-progress :value="$balance->allocated ? $balance->remaining() / $balance->allocated * 100 : 0" class="mt-1.5 h-1.5" />
            </div>
        @empty
            <p class="text-sm text-brand-500">No leave types configured yet.</p>
        @endforelse
    </div>
    @if ($pendingLeave)
        <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">{{ $pendingLeave }} request(s) waiting for approval.</p>
    @endif
    @if ($holidays->isNotEmpty())
        <div class="mt-5 border-t border-brand-100 pt-4">
            <p class="mb-2 text-xs font-semibold tracking-wide text-brand-500 uppercase">Upcoming holidays</p>
            @foreach ($holidays as $holiday)
                <div class="flex items-center justify-between py-1 text-sm"><span class="text-brand-700">{{ $holiday->name }}</span><span class="text-brand-500">{{ $holiday->date->format('D, M j') }}</span></div>
            @endforeach
        </div>
    @endif
</div>
