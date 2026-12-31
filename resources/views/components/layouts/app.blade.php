@props(['title' => 'Home'])
@php
    $user = auth()->user();
    $isStaff = $user->role === \App\Enums\Role::Employee;
    $nav = [
        'Overview' => [
            ['Home', 'dashboard', 'home', 'dashboard', null],
        ],
        'My work' => [
            ['Time clock', 'attendance.index', 'clock', 'attendance.*', null],
            ['Schedule', 'schedule.index', 'calendar', 'schedule.*', null],
            ['Tasks', 'tasks.index', 'tasks', 'tasks.*', null],
            ['Daily reports', 'daily-reports.index', 'report', 'daily-reports.*', null],
            ['Time off', 'leave.index', 'briefcase', ['leave.index', 'leave.create', 'leave.calendar'], null],
        ],
        'Team' => [
            ...($isStaff ? [] : [
                ['People', 'people.index', 'users', 'people.*', null],
                ['Departments', 'departments.index', 'building', 'departments.*', null],
            ]),
            ['Projects', 'projects.index', 'folder', 'projects.*', null],
            ['Messenger', 'messages.index', 'chat', 'messages.*', $navCounts['messages'] ?? 0],
            ['Announcements', 'announcements.index', 'megaphone', 'announcements.*', null],
            ...($isStaff ? [] : [['Performance', 'performance.index', 'star', ['performance.*', 'reviews.*', 'kudos.*'], null]]),
        ],
        'Services' => [
            ['Documents', 'documents.index', 'clip', 'documents.*', null],
            ...($isStaff && ! $hasOnboarding ? [] : [['Onboarding', 'onboarding.index', 'academic', 'onboarding.*', null]]),
            ...($isStaff && ! $hasAssets ? [] : [['Assets', 'assets.index', 'computer', 'assets.*', null]]),
            ['Expenses', 'expenses.index', 'receipt', 'expenses.*', $user->isManager() ? ($navCounts['expenses'] ?? 0) : null],
            ['Helpdesk', 'tickets.index', 'lifebuoy', 'tickets.*', $user->isAdmin() ? ($navCounts['tickets'] ?? 0) : null],
        ],
    ];

    if ($user->isManager()) {
        $nav['Manage'] = [
            ['Approvals', 'approvals.index', 'inbox', ['approvals.*', 'leave.approvals'], $navCounts['approvals'] ?? 0],
            ['Timecards', 'timecards.index', 'shield', 'timecards.*', null],
            ['Analytics', 'analytics.index', 'chart', 'analytics.*', null],
        ];

        if ($user->isAdmin()) {
            $nav['Manage'][] = ['Settings', 'settings.index', 'cog', ['settings.*', 'holidays.*', 'leave-types.*'], null];
        }
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen" x-data="{ sidebar: false }">
    {{-- Mobile overlay --}}
    <div x-show="sidebar" x-transition.opacity x-cloak class="fixed inset-0 z-30 bg-brand-950/50 lg:hidden" x-on:click="sidebar = false"></div>

    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-40 flex w-68 -translate-x-full flex-col bg-gradient-to-b from-brand-800 via-brand-900 to-brand-950 transition-transform lg:translate-x-0" :class="sidebar && 'translate-x-0'">
        <div class="flex h-20 items-center px-5">
            <x-brand />
        </div>
        <nav class="flex-1 space-y-4 overflow-y-auto px-3 pb-4" aria-label="Main">
            @foreach ($nav as $group => $items)
                <div>
                    <p class="px-3 pb-2 text-[11px] font-semibold tracking-[0.16em] text-brand-300/70 uppercase">{{ $group }}</p>
                    <div class="space-y-0.5">
                        @foreach ($items as [$label, $route, $icon, $pattern, $count])
                            <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs(...(array) $pattern)])>
                                <x-icon :name="$icon" class="size-[18px]" />
                                <span class="flex-1">{{ $label }}</span>
                                @if ($count)
                                    <span class="rounded-full bg-rust-500 px-2 py-0.5 text-[11px] font-semibold text-white">{{ $count }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
        <div class="border-t border-white/10 p-4">
            <div class="flex items-center gap-3">
                <x-avatar :user="$user" size="sm" class="ring-brand-700" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-white">{{ $user->name }}</p>
                    <p class="truncate text-xs text-brand-200">{{ $user->role->label() }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-lg p-2 text-brand-200 hover:bg-white/10 hover:text-white" aria-label="Log out" title="Log out"><x-icon name="logout" class="size-[18px]" /></button>
                </form>
            </div>
        </div>
    </aside>

    <div class="lg:pl-68">
        {{-- Top bar --}}
        <header class="sticky top-0 z-20 border-b border-brand-100 bg-white/85 backdrop-blur">
            <div class="flex h-16 items-center gap-3 px-4 sm:px-6 lg:px-8">
                <button class="rounded-lg p-2 text-brand-700 hover:bg-brand-50 lg:hidden" aria-label="Open menu" x-on:click="sidebar = true"><x-icon name="menu" /></button>
                <div x-data="liveClock" class="hidden sm:block">
                    <p class="font-display text-sm font-semibold text-brand-800" x-text="time"></p>
                    <p class="text-xs text-brand-500" x-text="date"></p>
                </div>
                <div class="flex-1"></div>

                @if ($todayAttendance?->isOnBreak())
                    <a href="{{ route('attendance.index') }}" class="badge bg-amber-100 px-3 py-1.5 text-amber-700"><span class="size-2 animate-pulse rounded-full bg-amber-500"></span> On break</a>
                @elseif ($todayAttendance?->isOpen())
                    <a href="{{ route('attendance.index') }}" class="badge bg-emerald-100 px-3 py-1.5 text-emerald-700"><span class="size-2 animate-pulse rounded-full bg-emerald-500"></span> Clocked in {{ $todayAttendance->clock_in_at->format('g:i A') }}</a>
                @else
                    <a href="{{ route('attendance.index') }}" class="btn-primary btn-sm"><x-icon name="play" class="size-4" /> Clock in</a>
                @endif

                {{-- Notifications --}}
                <div class="relative" x-data="{
                    open: false,
                    unread: {{ $unreadCount }},
                    toggle() {
                        this.open = ! this.open;
                        if (this.open && this.unread) {
                            this.unread = 0;
                            fetch('{{ route('notifications.read') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } });
                        }
                    },
                }">
                    <button class="relative rounded-lg p-2 text-brand-600 hover:bg-brand-50" aria-label="Notifications" x-on:click="toggle()">
                        <x-icon name="bell" />
                        @if ($unreadCount)
                            <span x-show="unread" class="absolute top-1 right-1 flex size-4 items-center justify-center rounded-full bg-rust-500 text-[10px] font-bold text-white">{{ min($unreadCount, 9) }}</span>
                        @endif
                    </button>
                    <div x-show="open" x-cloak x-transition x-on:click.outside="open = false" class="card absolute right-0 mt-2 w-80 overflow-hidden">
                        <div class="flex items-center justify-between border-b border-brand-100 px-4 py-3">
                            <p class="card-title text-sm">Notifications</p>
                        </div>
                        <div class="max-h-96 divide-y divide-brand-50 overflow-y-auto">
                            @forelse ($recentNotifications as $notification)
                                <a href="{{ route('notifications.open', $notification->id) }}" @class(['block px-4 py-3 hover:bg-brand-50', 'bg-aqua-50/60' => ! $notification->read_at])>
                                    <p class="text-sm font-semibold text-brand-800">{{ $notification->data['title'] }}</p>
                                    <p class="text-xs text-brand-500">{{ $notification->data['body'] }}</p>
                                    <p class="mt-1 text-[11px] text-brand-400">{{ $notification->created_at->diffForHumans() }}</p>
                                </a>
                            @empty
                                <x-empty icon="bell" title="You're all caught up" class="py-8" />
                            @endforelse
                        </div>
                    </div>
                </div>

                <a href="{{ route('profile.edit') }}" class="hidden items-center gap-2 rounded-lg p-1 pr-2 hover:bg-brand-50 sm:flex">
                    <x-avatar :user="$user" size="sm" />
                    <span class="text-sm font-medium text-brand-800">{{ $user->firstName() }}</span>
                </a>
            </div>
        </header>

        <main class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            @if (session('success'))
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)" x-transition class="mb-5 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    <x-icon name="check" class="size-5" /> <span class="flex-1">{{ session('success') }}</span>
                    <button x-on:click="show = false"><x-icon name="x" class="size-4" /></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-rust-200 bg-rust-50 px-4 py-3 text-sm text-rust-700">
                    <x-icon name="warning" class="mt-0.5 size-5" />
                    <ul class="space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="px-4 pb-6 text-xs text-brand-400 sm:px-6 lg:px-8">
            MetaLink Vision CRM · People &amp; HR module · Smarter CRM. Clearer vision.
        </footer>
    </div>
</body>
</html>
