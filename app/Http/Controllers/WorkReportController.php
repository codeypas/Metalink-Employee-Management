<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Services\WorkReportService;
use App\Support\DateInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A printable work report for one employee: by week, month, calendar year or UK tax year.
 */
class WorkReportController extends Controller
{
    public const PERIODS = ['week' => 'Week', 'month' => 'Month', 'year' => 'Year', 'tax_year' => 'Tax year'];

    public function __invoke(Request $request, User $person, WorkReportService $reports): View
    {
        $viewer = $request->user();
        abort_unless($viewer->canManage($person) || ($viewer->isAdmin() && $viewer->is($person)), 403);

        $period = is_string($request->input('period')) && isset(self::PERIODS[$request->input('period')]) ? $request->input('period') : 'month';
        $date = DateInput::date($request->input('date'), CarbonImmutable::today());
        [$from, $to, $label] = $this->range($period, $date);

        return view('people.work-report', [
            'person' => $person->load('department', 'manager'),
            'report' => $reports->build($person, $from, $to),
            'company' => collect(['company_name', 'company_address', 'company_number', 'company_email', 'company_phone'])->mapWithKeys(fn (string $key) => [$key => Setting::get($key)]),
            'periods' => self::PERIODS,
            'period' => $period,
            'date' => $date,
            'from' => $from,
            'to' => $to,
            'label' => $label,
        ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    private function range(string $period, CarbonImmutable $date): array
    {
        if ($period === 'tax_year') {
            $from = $date->setDate($date->year, 4, 6);
            $from = $date->lessThan($from) ? $from->subYear() : $from;

            return [$from, $from->addYear()->subDay(), "Tax year {$from->format('Y')}-{$from->addYear()->format('y')}"];
        }

        return match ($period) {
            'week' => [$date->startOfWeek(), $date->endOfWeek(), 'Week of '.$date->startOfWeek()->format('j F Y')],
            'year' => [$date->startOfYear(), $date->endOfYear(), 'Year '.$date->format('Y')],
            default => [$date->startOfMonth(), $date->endOfMonth(), $date->format('F Y')],
        };
    }
}
