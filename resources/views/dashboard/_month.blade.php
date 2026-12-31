{{-- The employee's month in plain words: days worked, hours worked and punctuality. --}}
<div class="card flex flex-col">
    <div class="card-header">
        <div>
            <h2 class="card-title">Your {{ now()->format('F') }}</h2>
            <p class="text-xs text-brand-500">So far this month</p>
        </div>
        <a href="{{ route('attendance.index') }}" class="text-xs font-medium text-aqua-600 hover:underline">History</a>
    </div>
    <dl class="grid flex-1 grid-cols-3 divide-x divide-brand-100">
        <div class="flex flex-col items-center justify-center gap-1 px-2 py-4 text-center">
            <span class="inline-flex size-9 items-center justify-center rounded-xl bg-brand-100 text-brand-800"><x-icon name="calendar" class="size-5" /></span>
            <dd class="font-display text-xl font-semibold whitespace-nowrap text-brand-900">{{ $monthSummary['present'] }}</dd>
            <dt class="text-xs text-brand-500">{{ Str::plural('day', $monthSummary['present']) }} worked</dt>
        </div>
        <div class="flex flex-col items-center justify-center gap-1 px-2 py-4 text-center">
            <span class="inline-flex size-9 items-center justify-center rounded-xl bg-aqua-100 text-aqua-600"><x-icon name="clock" class="size-5" /></span>
            <dd class="font-display text-xl font-semibold whitespace-nowrap text-brand-900">{{ \App\Support\Duration::hm($monthSummary['worked_seconds']) }}</dd>
            <dt class="text-xs text-brand-500">hours worked</dt>
        </div>
        <div class="flex flex-col items-center justify-center gap-1 px-2 py-4 text-center">
            <span @class(['inline-flex size-9 items-center justify-center rounded-xl', 'bg-rust-100 text-rust-600' => $monthSummary['late'], 'bg-emerald-100 text-emerald-700' => ! $monthSummary['late']])><x-icon :name="$monthSummary['late'] ? 'warning' : 'check'" class="size-5" /></span>
            <dd class="font-display text-xl font-semibold whitespace-nowrap text-brand-900">{{ $monthSummary['late'] }}</dd>
            <dt class="text-xs text-brand-500">
                @if ($monthSummary['late'])
                    late {{ Str::plural('arrival', $monthSummary['late']) }} · {{ \App\Support\Duration::minutes($monthSummary['late_minutes']) }}
                @else
                    late arrivals. Well done!
                @endif
            </dt>
        </div>
    </dl>
</div>
