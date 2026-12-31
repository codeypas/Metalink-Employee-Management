@php
    use App\Support\Duration;
    use App\Support\Money;

    $hours = fn (int $seconds) => number_format($seconds / 3600, 2);
    $link = fn (string $toPeriod, $toDate) => route('people.work-report', ['person' => $person, 'period' => $toPeriod, 'date' => $toDate->toDateString()]);
    $notes = array_filter([
        'Gross pay is before Income Tax (PAYE), National Insurance, pension and other deductions. This report is not a payslip.',
        'Breaks are unpaid. Pay uses the current hourly rate and does not include holiday pay, sick pay or expenses.',
        $report['unapproved_timecards'] ? "{$report['unapproved_timecards']} ".Str::plural('timecard', $report['unapproved_timecards']).' in this report '.($report['unapproved_timecards'] === 1 ? 'has' : 'have').' not been approved yet.' : null,
        $report['open_timecards'] ? 'A shift still in progress is listed with no hours until it ends.' : null,
        $report['pending_unscheduled'] ? "{$report['pending_unscheduled']} unscheduled ".Str::plural('shift', $report['pending_unscheduled']).' waiting for approval '.($report['pending_unscheduled'] === 1 ? 'is' : 'are').' not included.' : null,
        $report['rate'] <= 0 ? 'No hourly rate is set for this employee, so no pay can be worked out.' : null,
    ]);
@endphp
<x-layouts.app :title="'Work report - '.$person->name.' - '.$label">
    {{-- Choose the period, then print. Hidden on paper. --}}
    <div class="mx-auto mb-4 flex max-w-4xl flex-wrap items-center gap-3 print:hidden">
        <a href="{{ route('people.show', $person) }}" class="btn-ghost btn-sm"><x-icon name="chevron-left" class="size-4" /> {{ $person->firstName() }}</a>
        <nav class="flex gap-1 rounded-full bg-white p-1 shadow-card" aria-label="Report period">
            @foreach ($periods as $value => $name)
                <a href="{{ $link($value, $date) }}" @class(['tab rounded-full', 'active' => $period === $value]) @if ($period === $value) aria-current="page" @endif>{{ $name }}</a>
            @endforeach
        </nav>
        <div class="flex items-center gap-1 text-sm font-semibold text-brand-900">
            <a href="{{ $link($period, $from->subDay()) }}" class="btn-ghost btn-sm" aria-label="Previous period"><x-icon name="chevron-left" class="size-4" /></a>
            {{ $label }}
            <a href="{{ $link($period, $to->addDay()) }}" class="btn-ghost btn-sm" aria-label="Next period"><x-icon name="chevron-right" class="size-4" /></a>
        </div>
        <button type="button" class="btn-primary ml-auto" x-data x-on:click="window.print()"><x-icon name="download" class="size-4" /> Print / Save as PDF</button>
    </div>

    <article class="work-report card mx-auto max-w-4xl p-6 text-sm text-brand-900 sm:p-10">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-brand-800 pb-4">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/brand/logo-mark.png') }}" alt="" class="size-16 object-cover">
                <div>
                    <p class="text-lg font-bold">{{ $company['company_name'] }}</p>
                    @if ($company['company_address'])<p class="text-xs text-brand-600">{{ $company['company_address'] }}</p>@endif
                    <p class="text-xs text-brand-600">{{ collect([$company['company_phone'], $company['company_email']])->filter()->implode(' · ') }}</p>
                    @if ($company['company_number'])<p class="text-xs text-brand-600">Company no. {{ $company['company_number'] }}</p>@endif
                </div>
            </div>
            <div class="sm:text-right">
                <h1 class="text-xl font-bold">Employee Work Report</h1>
                <p class="font-semibold text-aqua-600">{{ $label }}</p>
                <p class="text-xs text-brand-600">{{ $from->format('d/m/Y') }} to {{ $to->format('d/m/Y') }}</p>
                <p class="text-xs text-brand-600">Ref: WR-{{ $person->employee_code ?? $person->id }}-{{ $from->format('Ymd') }}-{{ $to->format('Ymd') }}</p>
            </div>
        </header>

        <dl class="grid grid-cols-2 gap-x-8 gap-y-1.5 py-4 sm:grid-cols-3">
            @foreach (array_filter([
                'Employee' => $person->name,
                'Employee ID' => $person->employee_code,
                'Job title' => $person->job_title ?? $person->role->label(),
                'Department' => $person->department?->name,
                'Manager' => $person->manager?->name,
                'Employment' => str($person->employment_type)->replace('_', ' ')->ucfirst().', '.$person->contract_hours.' h/week',
                'Start date' => $person->join_date?->format('d/m/Y'),
                'Email' => $person->email,
                'Address' => $person->address,
            ]) as $term => $detail)
                <div class="min-w-0"><dt class="text-xs text-brand-500">{{ $term }}</dt><dd class="font-medium break-words">{{ $detail }}</dd></div>
            @endforeach
        </dl>

        <div class="overflow-x-auto print:overflow-visible">
            <table class="w-full text-left whitespace-nowrap tabular-nums">
                <thead>
                    <tr class="bg-brand-800 text-xs text-white [&>th]:px-2.5 [&>th]:py-2 [&>th]:font-semibold">
                        <th>Date</th><th>Day</th><th>Type</th><th class="text-right">Start</th><th class="text-right">End</th><th class="text-right">Break</th><th class="text-right">Total hours</th><th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['rows'] as $row)
                        <tr class="border-b border-brand-100 [&>td]:px-2.5 [&>td]:py-1.5 print:[&>td]:py-[2.5px]">
                            <td>{{ $row['date']->format('d/m/Y') }}</td>
                            <td>{{ $row['date']->format('D') }}</td>
                            <td>{{ $row['type'] }}</td>
                            <td class="text-right">{{ $row['start']?->format('H:i') ?? '—' }}</td>
                            <td class="text-right">{{ $row['end']?->format('H:i') ?? ($row['start'] ? 'In progress' : '—') }}@if ($row['end'] && ! $row['end']->isSameDay($row['start'])) <span class="text-xs">(+1)</span>@endif</td>
                            <td class="text-right">{{ Duration::hm($row['break_seconds']) }}</td>
                            <td class="text-right">{{ Duration::hm($row['worked_seconds']) }}</td>
                            <td class="text-right">{{ Money::format($row['amount']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 whitespace-normal text-center text-brand-500">No work recorded in this period.</td></tr>
                    @endforelse
                </tbody>
                {{-- Not a <tfoot>: browsers would repeat it on every printed page. --}}
                <tbody>
                    <tr class="border-t-2 border-brand-800 font-bold [&>td]:px-2.5 [&>td]:py-2">
                        <td colspan="5">Total</td>
                        <td class="text-right">{{ Duration::hm($report['break_seconds']) }}</td>
                        <td class="text-right">{{ Duration::hm($report['worked_seconds']) }}</td>
                        <td class="text-right">{{ Money::format($report['amount']) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <section class="mt-5 grid break-inside-avoid gap-5 sm:grid-cols-2 print:grid-cols-2">
            <dl class="space-y-1">
                @foreach ([
                    'Days worked' => $report['days'],
                    'Regular hours' => $hours($report['regular_seconds']),
                    'Unscheduled hours (approved)' => $hours($report['unscheduled_seconds']),
                    'Total hours' => $hours($report['worked_seconds']),
                    'Hourly rate' => Money::format($report['rate']),
                ] as $term => $detail)
                    <div class="flex justify-between border-b border-brand-100 pb-1"><dt class="text-brand-600">{{ $term }}</dt><dd class="font-semibold">{{ $detail }}</dd></div>
                @endforeach
            </dl>
            <div class="rounded-xl bg-aqua-100 p-4">
                <p class="text-xs font-semibold text-brand-600">Total amount to pay (gross)</p>
                <p class="text-3xl font-bold">{{ Money::format($report['amount']) }}</p>
                <p class="mt-1 text-xs"><span class="font-semibold">In words:</span> {{ Money::inWords($report['amount']) }}</p>
            </div>
        </section>

        <section class="mt-5 break-inside-avoid">
            <ul class="list-disc space-y-0.5 pl-4 text-xs text-brand-600">
                @foreach ($notes as $note)<li>{{ $note }}</li>@endforeach
            </ul>
            <div class="mt-12 print:mt-10 grid grid-cols-2 gap-10">
                @foreach (['Employee' => $person->name, 'Authorised by' => null] as $signer => $name)
                    <div class="border-t border-brand-800 pt-1 text-xs"><p class="font-semibold">{{ $signer }}@if ($name): {{ $name }}@endif</p><p class="text-brand-600">Signature and date</p></div>
                @endforeach
            </div>
            <p class="mt-5 text-xs text-brand-500">Prepared by {{ auth()->user()->name }} on {{ now()->format('d/m/Y') }} at {{ now()->format('H:i') }}</p>
        </section>
    </article>
</x-layouts.app>
