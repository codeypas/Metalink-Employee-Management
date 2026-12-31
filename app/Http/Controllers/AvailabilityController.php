<?php

namespace App\Http\Controllers;

use App\Models\Availability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AvailabilityController extends Controller
{
    public function edit(Request $request): View
    {
        $existing = $request->user()->availabilities()->get()->keyBy('weekday');

        return view('schedule.availability', ['existing' => $existing]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['required', 'array'],
            'days.*.is_available' => ['nullable', 'boolean'],
            'days.*.start_time' => ['nullable', 'date_format:H:i'],
            'days.*.end_time' => ['nullable', 'date_format:H:i'],
        ]);

        foreach (range(0, 6) as $weekday) {
            $day = $data['days'][$weekday] ?? [];
            Availability::query()->updateOrCreate(
                ['user_id' => $request->user()->id, 'weekday' => $weekday],
                [
                    'is_available' => (bool) ($day['is_available'] ?? false),
                    'start_time' => $day['start_time'] ?? null,
                    'end_time' => $day['end_time'] ?? null,
                ],
            );
        }

        return redirect()->route('schedule.index')->with('success', 'Your availability was saved.');
    }
}
