<x-layouts.app :title="$person->name">
    <div class="card mb-6 overflow-hidden">
        <div class="h-28 bg-gradient-to-r from-brand-900 via-brand-800 to-aqua-600"></div>
        <div class="flex flex-col gap-4 px-6 pb-6 sm:flex-row sm:items-end">
            <x-avatar :user="$person" size="xl" class="-mt-10 ring-4" />
            <div class="min-w-0 flex-1">
                <h1 class="font-display text-2xl font-semibold text-brand-900">{{ $person->name }}</h1>
                <p class="text-brand-600">{{ $person->job_title ?? $person->role->label() }} @if ($person->department) · <span style="color: {{ $person->department->color }}" class="font-medium">{{ $person->department->name }}</span>@endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if (! $person->is(auth()->user()))
                    @php $chat = \App\Models\Message::directChannel(auth()->id(), $person->id); @endphp
                    <a href="{{ route('messages.index', ['channel' => $chat]) }}" data-chat-button x-on:click.prevent="$dispatch('open-chat', '{{ $chat }}')" class="btn-secondary"><x-icon name="chat" class="size-4" /> Message</a>
                @endif
                @if ($canSeeDetails)
                    <a href="{{ route('performance.show', $person) }}" class="btn-secondary"><x-icon name="chart" class="size-4" /> Performance</a>
                @endif
                @if (auth()->user()->canManage($person) || (auth()->user()->isAdmin() && auth()->user()->is($person)))
                    <a href="{{ route('people.work-report', $person) }}" class="btn-secondary"><x-icon name="report" class="size-4" /> Work report</a>
                @endif
                @if (auth()->user()->canManage($person))
                    <button type="button" class="btn-secondary" x-data x-on:click="$dispatch('open-modal', 'reset-password')"><x-icon name="lock" class="size-4" /> Reset password</button>
                @endif
                @if (auth()->user()->isAdmin() && (auth()->user()->is($person) || auth()->user()->canManage($person)))
                    <a href="{{ route('people.edit', $person) }}" class="btn-primary"><x-icon name="pencil" class="size-4" /> Edit</a>
                @endif
            </div>
        </div>
    </div>

    @if (auth()->user()->canManage($person))
        <x-modal name="reset-password" title="Reset {{ $person->firstName() }}'s password">
            <form method="POST" action="{{ route('people.password', $person) }}" class="space-y-4">
                @csrf
                <p class="text-sm text-brand-600">Use this when {{ $person->firstName() }} has forgotten their password. They will be signed out of every device and notified. Leave both fields empty to generate a temporary password, which is shown to you once.</p>
                <x-input label="New password" name="password" type="password" autocomplete="new-password" hint="At least 10 characters, with letters and numbers." />
                <x-input label="Confirm new password" name="password_confirmation" type="password" autocomplete="new-password" />
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-ghost" x-on:click="open = false">Cancel</button>
                    <button class="btn-primary">Reset password</button>
                </div>
            </form>
        </x-modal>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6">
            <div class="card card-body space-y-3 text-sm">
                <h3 class="card-title mb-1">Contact and role</h3>
                <div class="flex justify-between gap-3"><span class="text-brand-500">Email</span><a href="mailto:{{ $person->email }}" class="truncate font-medium text-aqua-600">{{ $person->email }}</a></div>
                @if ($person->phone)<div class="flex justify-between gap-3"><span class="text-brand-500">Phone</span><span class="font-medium">{{ $person->phone }}</span></div>@endif
                <div class="flex justify-between gap-3"><span class="text-brand-500">Employee ID</span><span class="font-medium">{{ $person->employee_code ?? '—' }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-brand-500">Role</span><span class="font-medium">{{ $person->role->label() }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-brand-500">Reports to</span>@if ($person->manager)<a href="{{ route('people.show', $person->manager) }}" class="font-medium text-aqua-600">{{ $person->manager->name }}</a>@else<span>—</span>@endif</div>
                @if ($person->join_date)<div class="flex justify-between gap-3"><span class="text-brand-500">Joined</span><span class="font-medium">{{ $person->join_date->format('M j, Y') }}</span></div>@endif
                @if ($canSeeDetails)
                    <div class="flex justify-between gap-3"><span class="text-brand-500">Employment</span><span class="font-medium">{{ str($person->employment_type)->replace('_', ' ')->title() }}, {{ $person->contract_hours }}h/week</span></div>
                    @if ($person->birth_date)<div class="flex justify-between gap-3"><span class="text-brand-500">Birthday</span><span class="font-medium">{{ $person->birth_date->format('M j') }}</span></div>@endif
                    @if ($person->emergency_contact)<div class="flex justify-between gap-3"><span class="text-brand-500">Emergency</span><span class="text-right font-medium">{{ $person->emergency_contact }}</span></div>@endif
                @endif
            </div>

            @if ($person->directReports->isNotEmpty())
                <div class="card card-body">
                    <h3 class="card-title mb-3">Direct reports ({{ $person->directReports->count() }})</h3>
                    <div class="space-y-2">
                        @foreach ($person->directReports as $report)
                            <a href="{{ route('people.show', $report) }}" class="flex items-center gap-3 rounded-lg p-1.5 hover:bg-brand-50"><x-avatar :user="$report" size="sm" /><div><p class="text-sm font-medium text-brand-900">{{ $report->name }}</p><p class="text-xs text-brand-500">{{ $report->job_title }}</p></div></a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        @if ($canSeeDetails)
            <div class="space-y-6 xl:col-span-2">
                <div class="grid gap-4 sm:grid-cols-2">
                    @include('performance._score-card', ['score' => $score, 'title' => $person->is(auth()->user()) ? 'My performance' : 'Performance'])
                    <div class="card card-body">
                        <h3 class="card-title mb-3">Leave balances {{ now()->year }}</h3>
                        <div class="space-y-3">
                            @foreach ($balances as $balance)
                                <div>
                                    <div class="flex justify-between text-sm"><span class="text-brand-700">{{ $balance->leaveType->name }}</span><span class="font-semibold text-brand-900">{{ Number::format($balance->remaining(), maxPrecision: 1) }} / {{ Number::format($balance->allocated, maxPrecision: 1) }}</span></div>
                                    <x-progress :value="$balance->allocated ? $balance->remaining() / $balance->allocated * 100 : 0" class="mt-1" />
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Recent attendance</h3></div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Date</th><th>In</th><th>Out</th><th>Break</th><th>Worked</th><th></th></tr></thead>
                            <tbody>
                                @forelse ($recentAttendance as $day)
                                    <tr>
                                        <td>{{ $day->work_date->format('D, M j') }}</td>
                                        <td class="tabular-nums">{{ $day->clock_in_at?->format('g:i A') ?? '—' }}</td>
                                        <td class="tabular-nums">{{ $day->clock_out_at?->format('g:i A') ?? '—' }}</td>
                                        <td class="tabular-nums">{{ \App\Support\Duration::hm($day->break_seconds) }}</td>
                                        <td class="font-semibold tabular-nums">{{ \App\Support\Duration::hm($day->worked_seconds) }}</td>
                                        <td>@if ($day->is_late)<x-badge tone="rust">{{ $day->lateLabel() }}</x-badge>@endif @if ($day->status)<x-badge tone="amber">{{ $day->markedStatusLabel() }}</x-badge>@endif @if ($day->auto_closed)<x-badge tone="amber">Auto clock-out</x-badge>@endif</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-brand-500">No attendance yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="card card-body">
                        <h3 class="card-title mb-3">Assets</h3>
                        @forelse ($person->assets as $asset)
                            <div class="flex items-center justify-between border-b border-brand-50 py-2 text-sm last:border-0"><span><span class="font-medium text-brand-900">{{ $asset->name }}</span> <span class="text-brand-400">{{ $asset->asset_tag }}</span></span><x-badge>{{ \App\Models\Asset::CATEGORIES[$asset->category] ?? $asset->category }}</x-badge></div>
                        @empty
                            <p class="text-sm text-brand-500">No assets assigned.</p>
                        @endforelse
                    </div>
                    <div class="card card-body">
                        <h3 class="card-title mb-3">Documents</h3>
                        @forelse ($person->documents as $document)
                            <a href="{{ route('documents.download', $document) }}" class="flex items-center justify-between border-b border-brand-50 py-2 text-sm last:border-0 hover:text-aqua-600"><span class="flex items-center gap-2"><x-icon name="clip" class="size-4 text-brand-400" />{{ $document->title }}</span>@if ($document->expires_on)<span @class(['text-xs', 'font-semibold text-rust-600' => $document->expires_on->lte(today()->addDays(30))])>Expires {{ $document->expires_on->format('M j, Y') }}</span>@endif</a>
                        @empty
                            <p class="text-sm text-brand-500">No documents.</p>
                        @endforelse
                    </div>
                </div>

                @if ($person->kudosReceived->isNotEmpty())
                    <div class="card card-body">
                        <h3 class="card-title mb-3">Kudos received</h3>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($person->kudosReceived->sortByDesc('created_at')->take(6) as $kudo)
                                <div class="rounded-xl bg-aqua-50 p-3 text-sm"><p class="font-semibold text-aqua-600"><x-icon name="star" class="inline size-4" /> {{ \App\Models\Kudo::BADGES[$kudo->badge] ?? 'Kudos' }}</p><p class="mt-1 text-brand-700">“{{ $kudo->message }}”</p><p class="mt-1 text-xs text-brand-500">from {{ $kudo->sender->name }} · {{ $kudo->created_at->diffForHumans() }}</p></div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-layouts.app>
