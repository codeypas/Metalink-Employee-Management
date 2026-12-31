<x-layouts.app title="Settings">
    <x-page-header title="Settings" subtitle="Working hours, break rules, holidays and leave types." />

    <div class="grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ route('settings.update') }}" class="card xl:col-span-2">
            @csrf @method('PUT')
            <div class="card-header"><h3 class="card-title">Company and attendance rules</h3></div>
            <div class="grid gap-5 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <x-input label="Company name" name="company_name" :value="$settings['company_name']" required class="sm:col-span-2" />
                <x-input label="Currency" name="currency" :value="$settings['currency']" maxlength="5" required />
                <x-input label="Company address" name="company_address" :value="$settings['company_address']" maxlength="300" hint="Company details are printed on work reports." class="sm:col-span-2" />
                <x-input label="Company number" name="company_number" :value="$settings['company_number']" maxlength="20" hint="From Companies House" />
                <x-input label="Company email" name="company_email" type="email" :value="$settings['company_email']" />
                <x-input label="Company phone" name="company_phone" :value="$settings['company_phone']" maxlength="30" />
                <x-input label="Work starts" name="work_start" type="time" :value="$settings['work_start']" required />
                <x-input label="Work ends" name="work_end" type="time" :value="$settings['work_end']" required />
                <x-input label="Late after (grace minutes)" name="grace_minutes" type="number" min="0" max="120" :value="$settings['grace_minutes']" required />
                <x-input label="Daily break allowance (min)" name="break_allowance_minutes" type="number" min="0" max="240" :value="$settings['break_allowance_minutes']" required hint="Default 60 minutes" />
                <x-input label="Warn employee at (min)" name="break_warning_minutes" type="number" min="0" :value="$settings['break_warning_minutes']" required />
                <x-input label="Auto clock-out at" name="auto_clock_out" type="time" :value="$settings['auto_clock_out']" required hint="Closes days people forgot to end" />
                <div class="sm:col-span-2 lg:col-span-3">
                    <label class="label">Weekend days</label>
                    @php $weekend = array_filter(explode(',', (string) $settings['weekend_days']), 'strlen'); @endphp
                    <div class="flex flex-wrap gap-2">
                        @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $index => $label)
                            <label class="cursor-pointer"><input type="checkbox" name="weekend_days[]" value="{{ $index }}" @checked(in_array((string) $index, $weekend, true)) class="peer sr-only"><span class="inline-block rounded-lg border border-brand-200 px-3 py-1.5 text-sm font-medium text-brand-600 peer-checked:border-rust-500 peer-checked:bg-rust-500 peer-checked:text-white">{{ $label }}</span></label>
                        @endforeach
                    </div>
                </div>
                <x-input label="Office IP addresses (optional)" name="restrict_clock_in_ips" :value="$settings['restrict_clock_in_ips']" placeholder="203.0.113.10, 203.0.113.11" hint="When set, office clock-ins are only allowed from these IPs. Remote clock-ins are not affected." class="sm:col-span-2 lg:col-span-3" />
            </div>
            <div class="flex justify-end border-t border-brand-100 px-6 py-4"><button class="btn-primary">Save settings</button></div>
        </form>

        <div class="card">
            <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Holidays</h3></div>
            <form method="POST" action="{{ route('holidays.store') }}" class="space-y-3 border-b border-brand-100 p-5">
                @csrf
                <x-input name="name" placeholder="Holiday name" required />
                <div class="flex gap-2"><x-input name="date" type="date" required class="flex-1" /><button class="btn-teal">Add</button></div>
                <label class="flex items-center gap-2 text-sm text-brand-600"><input type="checkbox" name="is_optional" value="1" class="rounded border-brand-300 text-rust-500"> Optional (still counts as a working day)</label>
            </form>
            <div class="max-h-96 divide-y divide-brand-50 overflow-y-auto">
                @forelse ($holidays as $holiday)
                    <div class="flex items-center justify-between px-5 py-2.5 text-sm">
                        <div><p class="font-medium text-brand-900">{{ $holiday->name }} @if ($holiday->is_optional)<x-badge>Optional</x-badge>@endif</p><p class="text-xs text-brand-500">{{ $holiday->date->format('D, M j, Y') }}</p></div>
                        <form method="POST" action="{{ route('holidays.destroy', $holiday) }}" onsubmit="return confirm('Remove this holiday?')">@csrf @method('DELETE')<button class="rounded-lg p-1.5 text-brand-300 hover:bg-rust-50 hover:text-rust-600"><x-icon name="trash" class="size-4" /></button></form>
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-brand-500">No upcoming holidays.</p>
                @endforelse
            </div>
        </div>

        <div class="card xl:col-span-2">
            <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Leave types</h3><p class="text-xs text-brand-500">Set a yearly quota of 0 for unlimited types such as unpaid leave.</p></div>
            <div class="divide-y divide-brand-50">
                @foreach ($leaveTypes as $type)
                    <form method="POST" action="{{ route('leave-types.update', $type) }}" class="flex flex-wrap items-end gap-3 px-5 py-3">
                        @csrf @method('PUT')
                        <input type="color" name="color" value="{{ $type->color }}" class="h-10 w-12 cursor-pointer rounded-lg border border-brand-200">
                        <input name="name" value="{{ $type->name }}" class="input min-w-40 flex-1" required>
                        <input name="code" value="{{ $type->code }}" class="input w-24" required title="Code">
                        <input type="number" name="yearly_quota" value="{{ $type->yearly_quota + 0 }}" step="0.5" min="0" class="input w-24" title="Days per year (0 = unlimited)">
                        <label class="flex items-center gap-1.5 pb-2 text-xs text-brand-600"><input type="checkbox" name="is_paid" value="1" @checked($type->is_paid) class="rounded border-brand-300"> Paid</label>
                        <label class="flex items-center gap-1.5 pb-2 text-xs text-brand-600"><input type="checkbox" name="is_active" value="1" @checked($type->is_active) class="rounded border-brand-300"> Active</label>
                        <label class="flex items-center gap-1.5 pb-2 text-xs text-brand-600"><input type="checkbox" name="requires_document" value="1" @checked($type->requires_document) class="rounded border-brand-300"> Needs document</label>
                        <label class="flex items-center gap-1.5 pb-2 text-xs text-brand-600"><input type="checkbox" name="carry_forward" value="1" @checked($type->carry_forward) class="rounded border-brand-300"> Carry forward</label>
                        <button class="btn-secondary btn-sm mb-1">Save</button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('leave-types.store') }}" class="flex flex-wrap items-end gap-3 bg-brand-50/50 px-5 py-4">
                    @csrf
                    <input type="color" name="color" value="#16C7D9" class="h-10 w-12 cursor-pointer rounded-lg border border-brand-200">
                    <input name="name" class="input min-w-40 flex-1" placeholder="New leave type" required>
                    <input name="code" class="input w-24" placeholder="Code" required>
                    <input type="number" name="yearly_quota" value="0" step="0.5" min="0" class="input w-24" title="Days per year (0 = unlimited)">
                    <label class="flex items-center gap-1.5 pb-2 text-xs text-brand-600"><input type="checkbox" name="is_paid" value="1" checked class="rounded border-brand-300"> Paid</label>
                    <label class="flex items-center gap-1.5 pb-2 text-xs text-brand-600"><input type="checkbox" name="requires_document" value="1" class="rounded border-brand-300"> Needs document</label>
                    <input type="hidden" name="is_active" value="1">
                    <button class="btn-teal btn-sm mb-1">Add</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Recent activity</h3></div>
            <div class="divide-y divide-brand-50">
                @forelse ($logs as $log)
                    <div class="px-5 py-2.5 text-sm"><p class="text-brand-800"><span class="font-medium">{{ $log->user?->name ?? 'System' }}</span> · {{ str($log->action)->replace(['.', '_'], ' ') }}</p><p class="text-xs text-brand-400">{{ $log->created_at?->diffForHumans() }}</p></div>
                @empty
                    <p class="px-5 py-4 text-sm text-brand-500">No activity yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
