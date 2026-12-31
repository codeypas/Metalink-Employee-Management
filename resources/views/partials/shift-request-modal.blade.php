{{--
    "Request a change" for one of your own shifts: new times, swap with a colleague, or give it away.
    Open it with $dispatch('request-shift-change', { id, label, date, start, end }). Needs $colleagues (id => name).
--}}
<div x-data="{ req: {}, type: 'change' }" x-on:request-shift-change.window="req = $event.detail; type = 'change'; $dispatch('open-modal', 'shift-request')">
    <x-modal name="shift-request" title="Request a shift change">
        <form method="POST" :action="'{{ url('schedule/shifts') }}/' + req.id + '/swap'" class="space-y-4">
            @csrf
            <p class="rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-700">Your shift: <strong x-text="req.label"></strong></p>

            <fieldset>
                <legend class="label">What would you like?</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (['change' => ['Change times', 'clock'], 'swap' => ['Swap', 'swap'], 'drop' => ['Give away', 'inbox']] as $value => [$text, $icon])
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2.5 text-sm font-medium transition" :class="type === '{{ $value }}' ? 'border-aqua-600 bg-aqua-100 text-aqua-700' : 'border-brand-100 text-brand-700 hover:bg-brand-50'">
                            <input type="radio" name="type" value="{{ $value }}" x-model="type" class="sr-only">
                            <x-icon :name="$icon" class="size-4" /> {{ $text }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div x-show="type === 'change'" class="grid gap-3 sm:grid-cols-3">
                <div><label class="label" for="req-date">Day</label><input id="req-date" type="date" name="date" :value="req.date" min="{{ today()->toDateString() }}" class="input" :disabled="type !== 'change'" required></div>
                <div><label class="label" for="req-start">Start</label><input id="req-start" type="time" name="start_time" :value="req.start" class="input" :disabled="type !== 'change'" required></div>
                <div><label class="label" for="req-end">End</label><input id="req-end" type="time" name="end_time" :value="req.end" class="input" :disabled="type !== 'change'" required></div>
            </div>

            <div x-show="type === 'swap'">
                <label class="label" for="req-target">Swap with</label>
                <select id="req-target" name="target_user_id" class="input" :disabled="type !== 'swap'" required>
                    <option value="">Choose a colleague</option>
                    @foreach ($colleagues as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
                @if ($colleagues->isEmpty())<p class="mt-1 text-xs text-brand-500">No colleagues in your department yet.</p>@endif
            </div>

            <p x-show="type === 'drop'" class="text-sm text-brand-600">If approved, the shift becomes an open shift that a colleague can claim.</p>

            <div>
                <label class="label" for="req-reason">Reason</label>
                <textarea id="req-reason" name="reason" rows="2" maxlength="500" class="input" placeholder="e.g. Doctor's appointment in the morning" required></textarea>
            </div>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" class="btn-ghost" x-on:click="$dispatch('close-modal')">Cancel</button>
                <button class="btn-primary">Send to my manager</button>
            </div>
        </form>
    </x-modal>
</div>
