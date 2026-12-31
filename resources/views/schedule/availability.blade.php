<x-layouts.app title="My availability">
    <x-page-header title="My availability" subtitle="Tell your manager when you can work. It shows on the schedule while they plan.">
        <a href="{{ route('schedule.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Back to schedule</a>
    </x-page-header>

    <form method="POST" action="{{ route('schedule.availability.update') }}" class="card max-w-3xl">
        @csrf @method('PUT')
        <div class="divide-y divide-brand-50">
            @foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday)
                @php $row = $existing->get($weekday); $available = $row ? $row->is_available : ! in_array($weekday, \App\Models\Setting::weekendDays(), true); @endphp
                <div class="flex flex-wrap items-center gap-4 px-5 py-4" x-data="{ on: {{ $available ? 'true' : 'false' }} }">
                    <label class="flex w-40 items-center gap-3">
                        <input type="hidden" name="days[{{ $weekday }}][is_available]" value="0">
                        <input type="checkbox" name="days[{{ $weekday }}][is_available]" value="1" x-model="on" class="size-5 rounded border-brand-300 text-rust-500 focus:ring-aqua-400">
                        <span class="font-medium text-brand-900">{{ \App\Models\Availability::WEEKDAYS[$weekday] }}</span>
                    </label>
                    <div class="flex items-center gap-2" x-show="on">
                        <input type="time" name="days[{{ $weekday }}][start_time]" value="{{ $row?->start_time ? substr($row->start_time, 0, 5) : '09:00' }}" class="input w-32">
                        <span class="text-brand-400">to</span>
                        <input type="time" name="days[{{ $weekday }}][end_time]" value="{{ $row?->end_time ? substr($row->end_time, 0, 5) : '18:00' }}" class="input w-32">
                    </div>
                    <span class="text-sm text-brand-400" x-show="! on">Not available</span>
                </div>
            @endforeach
        </div>
        <div class="flex justify-end border-t border-brand-100 px-5 py-4"><button class="btn-primary">Save availability</button></div>
    </form>
</x-layouts.app>
