<x-layouts.app title="Request time off">
    <x-page-header title="Request time off" subtitle="Weekends and company holidays are not counted.">
        <a href="{{ route('leave.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Back</a>
    </x-page-header>

    <form method="POST" action="{{ route('leave.store') }}" enctype="multipart/form-data" class="card max-w-2xl"
          x-data="{ type: '{{ old('leave_type_id', $types->first()?->id) }}', start: '{{ old('start_date', today()->toDateString()) }}', end: '{{ old('end_date', today()->toDateString()) }}', balances: {{ Js::from($balances) }}, docs: {{ Js::from($types->pluck('requires_document', 'id')) }} }">
        @csrf
        <div class="space-y-5 p-6">
            <div>
                <label class="label">Leave type</label>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($types as $type)
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 transition" :class="type == '{{ $type->id }}' ? 'border-aqua-400 bg-aqua-50 ring-2 ring-aqua-100' : 'border-brand-100 hover:border-brand-200'">
                            <input type="radio" name="leave_type_id" value="{{ $type->id }}" x-model="type" class="sr-only">
                            <span class="size-3 rounded-full" style="background: {{ $type->color }}"></span>
                            <span class="flex-1 text-sm font-medium text-brand-900">{{ $type->name }}</span>
                            <span class="text-xs text-brand-500">{{ $balances[$type->id] === null ? 'No limit' : rtrim(rtrim(number_format($balances[$type->id], 1), '0'), '.').' left' }}</span>
                        </label>
                    @endforeach
                </div>
                @error('leave_type_id')<p class="mt-1 text-xs font-medium text-rust-600">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="start_date">From</label><input type="date" id="start_date" name="start_date" class="input" x-model="start" x-on:change="if (end < start) end = start" required></div>
                <div><label class="label" for="end_date">To</label><input type="date" id="end_date" name="end_date" class="input" x-model="end" :min="start" required></div>
            </div>
            <div x-show="start === end">
                <x-select label="Duration" name="half_day" :options="['first_half' => 'Half day, morning', 'second_half' => 'Half day, afternoon']" placeholder="Full day" />
            </div>
            <x-textarea label="Reason" name="reason" rows="3" placeholder="Optional for most leave types" />
            <div>
                <label class="label">Supporting document <span class="font-normal text-brand-400" x-show="!docs[type]">(optional)</span><span class="font-normal text-rust-600" x-show="docs[type]">(required for this type)</span></label>
                <input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm text-brand-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-brand-800 hover:file:bg-brand-200">
                @error('attachment')<p class="mt-1 text-xs font-medium text-rust-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="flex items-center justify-between gap-3 border-t border-brand-100 px-6 py-4">
            <p class="text-xs text-brand-500">Your manager is notified as soon as you submit.</p>
            <button class="btn-primary">Submit request</button>
        </div>
    </form>
</x-layouts.app>
