<x-layouts.app title="Analytics">
    <x-page-header title="Analytics" :subtitle="$month->format('F Y').' · '.$kpis['headcount'].' people in scope'">
        <form method="GET"><input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" class="input w-44" onchange="this.form.submit()"></form>
        <a href="{{ route('timecards.export', ['from' => $month->startOfMonth()->toDateString(), 'to' => $month->endOfMonth()->toDateString()]) }}" class="btn-secondary"><x-icon name="download" class="size-4" /> Payroll CSV</a>
    </x-page-header>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-stat label="Attendance rate" :value="$kpis['attendance_rate'].'%'" icon="users" tone="green" />
        <x-stat label="Avg. hours / day" :value="$kpis['avg_hours'].'h'" icon="clock" tone="aqua" />
        <x-stat label="Late arrivals" :value="$kpis['late']" :hint="$kpis['overruns'].' break overruns'" icon="warning" tone="rust" />
        <x-stat label="Leave days taken" :value="rtrim(rtrim(number_format($kpis['leave_days'], 1), '0'), '.')" icon="briefcase" tone="amber" />
        <x-stat label="Tasks completed" :value="$kpis['tasks_done']" :hint="$kpis['overdue'].' overdue now'" icon="tasks" tone="green" />
        <x-stat label="Labour cost (actual)" :value="$currency.' '.number_format($kpis['actual_cost'])" icon="currency" />
        <x-stat label="Labour cost (scheduled)" :value="$currency.' '.number_format($kpis['scheduled_cost'])" icon="calendar" tone="aqua" />
        @php $variance = $kpis['actual_cost'] - $kpis['scheduled_cost']; @endphp
        <x-stat label="Cost variance" :value="($variance > 0 ? '+' : '').number_format($variance)" :hint="$variance > 0 ? 'Over schedule' : 'Within schedule'" icon="chart" :tone="$variance > 0 ? 'rust' : 'green'" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="card card-body xl:col-span-2">
            <h3 class="card-title mb-3">Daily attendance</h3>
            <div class="h-64" x-data="chart({{ Js::from([
                'type' => 'bar',
                'data' => ['labels' => $daily['labels'], 'datasets' => [
                    ['label' => 'Present', 'data' => $daily['present'], 'backgroundColor' => '#16C7D9', 'borderRadius' => 4],
                    ['label' => 'Late', 'data' => $daily['late'], 'backgroundColor' => '#C2412C', 'borderRadius' => 4],
                ]],
                'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
            ]) }})"><canvas x-ref="canvas"></canvas></div>
        </div>
        <div class="card card-body">
            <h3 class="card-title mb-3">Leave by type</h3>
            @if ($leaveByType->isEmpty())
                <x-empty icon="briefcase" title="No approved leave this month" />
            @else
                <div class="h-64" x-data="chart({{ Js::from([
                    'type' => 'doughnut',
                    'data' => ['labels' => $leaveByType->pluck('name'), 'datasets' => [['data' => $leaveByType->pluck('days'), 'backgroundColor' => $leaveByType->pluck('color'), 'borderWidth' => 0]]],
                    'options' => ['maintainAspectRatio' => false, 'cutout' => '65%', 'plugins' => ['legend' => ['position' => 'bottom']]],
                ]) }})"><canvas x-ref="canvas"></canvas></div>
            @endif
        </div>
        <div class="card card-body xl:col-span-2">
            <h3 class="card-title mb-3">Task throughput, last 8 weeks</h3>
            <div class="h-64" x-data="chart({{ Js::from([
                'type' => 'line',
                'data' => ['labels' => $throughput['labels'], 'datasets' => [
                    ['label' => 'Assigned', 'data' => $throughput['created'], 'borderColor' => '#063F46', 'backgroundColor' => '#063F46', 'tension' => 0.35],
                    ['label' => 'Completed', 'data' => $throughput['done'], 'borderColor' => '#16C7D9', 'backgroundColor' => 'rgba(22,199,217,0.15)', 'fill' => true, 'tension' => 0.35],
                ]],
                'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]],
            ]) }})"><canvas x-ref="canvas"></canvas></div>
        </div>
        <div class="card card-body space-y-5">
            <div>
                <h3 class="card-title mb-3">Top performers</h3>
                @foreach ($topPerformers as $row)
                    <a href="{{ route('performance.show', $row['user']) }}" class="flex items-center gap-3 py-1.5"><x-avatar :user="$row['user']" size="sm" /><span class="flex-1 truncate text-sm font-medium text-brand-900">{{ $row['user']->name }}</span><span class="font-semibold text-emerald-600">{{ $row['total'] }}</span></a>
                @endforeach
            </div>
            <div class="border-t border-brand-100 pt-4">
                <h3 class="card-title mb-3">Needs attention</h3>
                @foreach ($needsAttention as $row)
                    <a href="{{ route('performance.show', $row['user']) }}" class="flex items-center gap-3 py-1.5"><x-avatar :user="$row['user']" size="sm" /><span class="flex-1 truncate text-sm font-medium text-brand-900">{{ $row['user']->name }}</span><span class="font-semibold text-rust-600">{{ $row['total'] }}</span></a>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card mt-6">
        <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">By department</h3></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Department</th><th>Attendance</th><th>Avg. hours</th><th class="text-right">Scheduled cost</th><th class="text-right">Actual cost</th></tr></thead>
                <tbody>
                    @foreach ($byDepartment as $row)
                        <tr>
                            <td><span class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $row['color'] }}"></span><span class="font-medium text-brand-900">{{ $row['name'] }}</span></span></td>
                            <td><div class="flex items-center gap-2"><x-progress :value="$row['attendance_rate']" class="w-24" /><span>{{ $row['attendance_rate'] }}%</span></div></td>
                            <td>{{ $row['avg_hours'] }}h</td>
                            <td class="text-right tabular-nums">{{ number_format($row['scheduled_cost']) }}</td>
                            <td @class(['text-right font-semibold tabular-nums', 'text-rust-600' => $row['actual_cost'] > $row['scheduled_cost'] && $row['scheduled_cost'] > 0])>{{ number_format($row['actual_cost']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
