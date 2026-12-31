{{-- A button that opens the shared "Manage attendance" window (partials.attendance-modal) for one person and day. --}}
@props(['person', 'record' => null])
@php
    use App\Models\AttendanceDay;

    $state = match (true) {
        $record?->isOnBreak() ?? false => 'break',
        $record?->isOpen() ?? false => 'working',
        $record?->clock_out_at !== null => 'done',
        $record?->status !== null => $record->status,
        default => 'absent',
    };
    $date = $record?->work_date ?? today();
    $payload = [
        'name' => $person->name,
        'state' => $state,
        'isToday' => $date->isToday(),
        'date' => $date->toDateString(),
        'dateLabel' => $date->isToday() ? 'today' : $date->format('D j M'),
        'startedAt' => $record?->clock_in_at?->format($date->isToday() ? 'g:i A' : 'D j M, g:i A'),
        'clockedIn' => (bool) $record?->clock_in_at,
        'hasStatus' => (bool) $record?->status,
        'clockIn' => $record?->clock_in_at?->format('H:i') ?? '',
        'clockOut' => $record?->clock_out_at?->format('H:i') ?? '',
        'breakMinutes' => intdiv($record?->currentBreakSeconds() ?? 0, 60),
        'editable' => AttendanceDay::isEditableDate($date),
        'urls' => [
            'clockIn' => route('team-attendance.clock-in', $person),
            'clockOut' => route('team-attendance.clock-out', $person),
            'breakStart' => route('team-attendance.break.start', $person),
            'breakEnd' => route('team-attendance.break.end', $person),
            'status' => route('team-attendance.status', $person),
            'edit' => route('team-attendance.edit', $person),
        ],
    ];
@endphp
<button type="button" {{ $attributes->has('class') ? $attributes : $attributes->merge(['class' => 'btn-ghost btn-sm']) }} x-on:click="$dispatch('manage-attendance', {{ Js::from($payload) }})">{{ $slot->isEmpty() ? 'Manage' : $slot }}</button>
