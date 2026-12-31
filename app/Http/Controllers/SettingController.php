<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    private const KEYS = [
        'company_name', 'company_address', 'company_number', 'company_email', 'company_phone', 'work_start', 'work_end', 'grace_minutes', 'break_allowance_minutes', 'break_warning_minutes',
        'auto_clock_out', 'weekend_days', 'currency', 'restrict_clock_in_ips',
    ];

    public function index(): View
    {
        return view('settings.index', [
            'settings' => collect(self::KEYS)->mapWithKeys(fn (string $key) => [$key => Setting::get($key)]),
            'holidays' => Holiday::query()->whereYear('date', '>=', now()->year)->orderBy('date')->get(),
            'leaveTypes' => LeaveType::query()->orderBy('name')->get(),
            'logs' => ActivityLog::query()->with('user:id,name')->latest('created_at')->limit(15)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:100'],
            'company_address' => ['nullable', 'string', 'max:300'],
            'company_number' => ['nullable', 'string', 'max:20'],
            'company_email' => ['nullable', 'email', 'max:150'],
            'company_phone' => ['nullable', 'string', 'max:30'],
            'work_start' => ['required', 'date_format:H:i'],
            'work_end' => ['required', 'date_format:H:i', 'after:work_start'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'break_allowance_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'break_warning_minutes' => ['required', 'integer', 'min:0', 'lte:break_allowance_minutes'],
            'auto_clock_out' => ['required', 'date_format:H:i'],
            'weekend_days' => ['nullable', 'array'],
            'weekend_days.*' => ['integer', 'between:0,6'],
            'currency' => ['required', 'string', 'max:5'],
            'restrict_clock_in_ips' => ['nullable', 'string', 'max:500'],
        ]);

        $data['weekend_days'] = implode(',', $data['weekend_days'] ?? []);

        foreach ($data as $key => $value) {
            Setting::put($key, $value ?? '');
        }

        ActivityLog::record('settings.updated');

        return back()->with('success', 'Settings saved.');
    }
}
