@props(['title' => 'Home'])
@php
    $user = auth()->user();
    $isStaff = $user->role === \App\Enums\Role::Employee;

    if ($isStaff) {
        // Employees: only the pages they use every day.
        $nav = [
            '' => [
                ['Home', 'dashboard', 'home', 'dashboard', null],
                ['Time clock', 'attendance.index', 'clock', 'attendance.*', null],
                ['Schedule', 'schedule.index', 'calendar', 'schedule.*', null],
                ['Time off', 'leave.index', 'plane', ['leave.index', 'leave.create', 'leave.calendar'], null],
                ['Tasks', 'tasks.index', 'tasks', 'tasks.*', null],
            ],
            'Work' => [
                ['Projects', 'projects.index', 'briefcase', 'projects.*', null],
                ['Daily reports', 'daily-reports.index', 'report', 'daily-reports.*', null],
            ],
            'More' => [
                ['Documents', 'documents.index', 'folder', 'documents.*', null],
                ['Expenses', 'expenses.index', 'card', 'expenses.*', null],
                ['Helpdesk', 'tickets.index', 'headset', 'tickets.*', null],
                ...($hasOnboarding ? [['Onboarding', 'onboarding.index', 'academic', 'onboarding.*', null]] : []),
                ...($hasAssets ? [['Assets', 'assets.index', 'computer', 'assets.*', null]] : []),
            ],
        ];
    } else {
        $nav = [
            '' => [
                ['Home', 'dashboard', 'home', 'dashboard', null],
            ],
            'My work' => [
                ['Time clock', 'attendance.index', 'clock', 'attendance.*', null],
                ['Schedule', 'schedule.index', 'calendar', 'schedule.*', null],
                ['Time off', 'leave.index', 'plane', ['leave.index', 'leave.create', 'leave.calendar'], null],
                ['Tasks', 'tasks.index', 'tasks', 'tasks.*', null],
                ['Daily reports', 'daily-reports.index', 'report', 'daily-reports.*', null],
            ],
            'Manage' => [
                ['Approvals', 'approvals.index', 'inbox', ['approvals.*', 'leave.approvals'], $navCounts['approvals'] ?? 0],
                ['Timecards', 'timecards.index', 'shield', 'timecards.*', null],
                ['Analytics', 'analytics.index', 'chart', 'analytics.*', null],
                ...($user->isAdmin() ? [['Settings', 'settings.index', 'cog', ['settings.*', 'holidays.*', 'leave-types.*'], null]] : []),
            ],
            'Team' => [
                ['People', 'people.index', 'users', 'people.*', null],
                ['Departments', 'departments.index', 'building', 'departments.*', null],
                ['Projects', 'projects.index', 'briefcase', 'projects.*', null],
                ['Announcements', 'announcements.index', 'megaphone', 'announcements.*', null],
                ['Performance', 'performance.index', 'star', ['performance.*', 'reviews.*', 'kudos.*'], null],
            ],
            'Services' => [
                ['Documents', 'documents.index', 'folder', 'documents.*', null],
                ['Onboarding', 'onboarding.index', 'academic', 'onboarding.*', null],
                ['Assets', 'assets.index', 'computer', 'assets.*', null],
                ['Expenses', 'expenses.index', 'card', 'expenses.*', $navCounts['expenses'] ?? 0],
                ['Helpdesk', 'tickets.index', 'headset', 'tickets.*', $user->isAdmin() ? ($navCounts['tickets'] ?? 0) : null],
            ],
        ];
    }

    // Phone tab bar: the five things people open most.
    $tabs = [
        ['Home', 'dashboard', 'home', 'dashboard', null],
        ['Schedule', 'schedule.index', 'calendar', 'schedule.*', null],
        ['Clock', 'attendance.index', 'clock', 'attendance.*', null],
        ['Time off', 'leave.index', 'plane', ['leave.index', 'leave.create', 'leave.calendar'], null],
        ['Messages', 'messages.index', 'chat', 'messages.*', 'live:unreadMessages'],
    ];

    $isMenuPage = collect($nav)->flatten(1)->contains(fn (array $item) => request()->routeIs($item[1]));

    // Pages the search box can jump to: exactly what this person has in the menu.
    $searchPages = collect($nav)->flatten(1)
        ->map(fn (array $item) => ['type' => 'Page', 'title' => $item[0], 'url' => route($item[1])])
        ->push(['type' => 'Page', 'title' => 'Messages', 'url' => route('messages.index')], ['type' => 'Page', 'title' => 'Request time off', 'url' => route('leave.create')], ['type' => 'Page', 'title' => 'My profile', 'url' => route('profile.edit')])
        ->values();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen" x-data="{ sidebar: false }" x-init="$store.live.start({{ Js::from(['url' => route('live'), 'since' => now()->toIso8601String(), 'unreadNotifications' => $unreadCount, 'unreadMessages' => $navCounts['messages'] ?? 0]) }})">
    {{-- Mobile overlay --}}
    <div x-show="sidebar" x-transition.opacity x-cloak class="fixed inset-0 z-30 bg-brand-950/50 lg:hidden" x-on:click="sidebar = false"></div>

    {{-- Sidebar --}}
    <aside class="fixed print:hidden inset-y-0 left-0 z-40 flex w-60 -translate-x-full flex-col border-r border-brand-100 bg-gradient-to-b from-white to-aqua-50 transition-transform lg:translate-x-0" :class="sidebar && 'translate-x-0'">
        <div class="flex h-20 items-center px-5">
            <x-brand :dark="false" />
        </div>
        <nav class="flex-1 space-y-5 overflow-y-auto px-3 pt-1 pb-4" aria-label="Main">
            @foreach ($nav as $group => $items)
                <div>
                    @if ($group !== '')
                        <p class="px-3 pb-2 text-[11px] font-semibold tracking-[0.16em] text-brand-500 uppercase">{{ $group }}</p>
                    @endif
                    <div class="space-y-0.5">
                        @foreach ($items as [$label, $route, $icon, $pattern, $count])
                            <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs(...(array) $pattern)]) @if (request()->routeIs(...(array) $pattern)) aria-current="page" @endif>
                                <span class="nav-icon"><x-icon :name="$icon" class="size-5" /></span>
                                <span class="flex-1">{{ $label }}</span>
                                <x-nav-count :count="$count" class="rounded-full bg-rust-500 px-2 py-0.5 text-[11px] font-semibold text-white" />
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
        <div class="border-t border-brand-100 p-4">
            <div class="flex items-center gap-3">
                <x-avatar :user="$user" size="sm" class="ring-white" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-brand-900">{{ $user->name }}</p>
                    <p class="truncate text-xs text-brand-500">{{ $user->role->label() }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-lg p-2 text-brand-500 hover:bg-brand-100 hover:text-brand-900" aria-label="Log out" title="Log out"><x-icon name="logout" class="size-[18px]" /></button>
                </form>
            </div>
        </div>
    </aside>

    <div class="lg:pl-60 print:pl-0">
        {{-- Top bar --}}
        <header class="sticky print:hidden top-0 z-20 border-b border-brand-100 bg-white/85 backdrop-blur">
            <div class="flex h-16 items-center gap-1.5 px-3 sm:gap-3 sm:px-6 lg:px-7">
                <button class="rounded-lg p-2 text-brand-700 hover:bg-brand-50 lg:hidden" aria-label="Open menu" x-on:click="sidebar = true"><x-icon name="menu" /></button>
                {{-- Back: only on pages that are not in the menu. Menu pages are just remembered, so Back can return to them. --}}
                @if ($isMenuPage)
                    <span hidden x-data="backButton({{ $user->id }})"></span>
                @else
                    <a href="{{ route('dashboard') }}" x-data="backButton({{ $user->id }})" :href="previous ?? $el.href" x-on:click="leave($event)"
                       class="flex shrink-0 items-center gap-1.5 rounded-lg p-2 text-sm font-semibold text-brand-700 hover:bg-brand-50 sm:bg-brand-50 sm:pr-3 sm:hover:bg-brand-100" aria-label="Back" title="Back to the previous page">
                        <x-icon name="chevron-left" class="size-5" /><span class="hidden sm:inline">Back</span>
                    </a>
                @endif
                <p class="truncate text-base font-semibold text-brand-900 sm:hidden">{{ $title }}</p>
                <div x-data="liveClock('{{ config('app.timezone') }}')" class="hidden items-center gap-3 border-r border-brand-200 pr-6 md:flex">
                    <x-icon name="clock" class="size-7 text-brand-700" />
                    <div class="w-32">
                        <p class="text-sm font-semibold text-brand-900" x-text="time">{{ now()->format('g:i A') }}</p>
                        <p class="text-xs text-brand-500" x-text="date">{{ now()->format('l, M j') }}</p>
                    </div>
                </div>

                {{-- Search: menu pages straight away, then tasks, projects, documents and people from the server --}}
                <div class="flex flex-1 justify-end sm:justify-start md:pl-3" x-data="quickSearch({{ Js::from(['url' => route('search'), 'pages' => $searchPages]) }})" x-on:keydown.window="shortcut($event)" x-on:click.outside="close()">
                    <button type="button" class="rounded-lg p-2 text-brand-700 hover:bg-brand-50 sm:hidden" aria-label="Search" x-on:click="show()"><x-icon name="search" /></button>
                    <div class="hidden w-full max-w-xl sm:relative sm:block" :class="expanded && 'max-sm:absolute max-sm:inset-x-3 max-sm:top-2.5 max-sm:z-10 max-sm:block! max-sm:w-auto'">
                        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-brand-700" />
                        <input x-ref="input" x-model="query" x-on:input="search()" x-on:focus="open = true" x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="go()" x-on:keydown.escape="close()"
                               type="search" placeholder="Search anything..." maxlength="100" autocomplete="off" aria-label="Search" role="combobox" aria-controls="search-results" :aria-expanded="open && query.trim() !== ''"
                               class="search-input">
                        <div id="search-results" role="listbox" x-show="open && query.trim() !== ''" x-cloak class="card absolute inset-x-0 top-full mt-2 max-h-96 overflow-y-auto p-2 shadow-xl">
                            <template x-for="(result, index) in results" :key="result.url">
                                <a :href="result.url" role="option" :aria-selected="index === selected" x-on:mouseenter="selected = index" class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm text-brand-900" :class="index === selected && 'bg-aqua-100'">
                                    <span class="truncate font-medium" x-text="result.title"></span>
                                    <span class="shrink-0 text-xs text-brand-500" x-text="result.type"></span>
                                </a>
                            </template>
                            <p x-show="! results.length" class="px-3 py-2 text-sm text-brand-500" x-text="message"></p>
                        </div>
                    </div>
                </div>

                @if ($todayAttendance?->isOnBreak())
                    <a href="{{ route('attendance.index') }}" class="badge bg-amber-100 px-3 py-1.5 text-amber-700"><span class="size-2 animate-pulse rounded-full bg-amber-500"></span> On break</a>
                @elseif ($todayAttendance?->isOpen())
                    <a href="{{ route('attendance.index') }}" class="badge bg-emerald-100 px-3 py-1.5 text-emerald-700"><span class="size-2 animate-pulse rounded-full bg-emerald-500"></span> <span class="hidden sm:inline">Clocked in</span> {{ $todayAttendance->clock_in_at->format('g:i A') }}</a>
                @elseif (! $todayAttendance?->clock_in_at)
                    <a href="{{ route('attendance.index') }}" class="btn-primary btn-sm shrink-0" aria-label="Clock in" title="Clock in"><x-icon name="play" class="size-4" /> <span class="hidden sm:inline">Clock in</span></a>
                @endif

                {{-- Notifications (live) --}}
                <div class="relative" x-data="{
                    open: false,
                    toggle() {
                        this.open = ! this.open;
                        if (this.open && $store.live.unreadNotifications) {
                            $store.live.unreadNotifications = 0;
                            fetch('{{ route('notifications.read') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                        }
                    },
                }">
                    <button class="relative rounded-lg p-2 text-brand-600 hover:bg-brand-50" aria-label="Notifications" :aria-expanded="open" x-on:click="toggle()">
                        <x-icon name="bell" />
                        <span x-show="$store.live.unreadNotifications" x-cloak x-text="Math.min($store.live.unreadNotifications, 9) + ($store.live.unreadNotifications > 9 ? '+' : '')" class="absolute top-0.5 right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rust-500 px-1 text-[10px] font-bold text-white"></span>
                    </button>
                    <div x-show="open" x-cloak x-transition x-on:click.outside="open = false" class="card fixed inset-x-3 top-16 overflow-hidden sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 sm:w-96">
                        <div class="border-b border-brand-100 px-4 py-3">
                            <p class="card-title text-sm">Notifications</p>
                        </div>
                        <div class="max-h-[70vh] divide-y divide-brand-50 overflow-y-auto sm:max-h-96">
                            <template x-for="item in $store.live.fresh" :key="item.id">
                                <a :href="item.url" class="block bg-aqua-50/60 px-4 py-3 hover:bg-brand-50">
                                    <p class="text-sm font-semibold text-brand-800" x-text="item.title"></p>
                                    <p class="text-xs text-brand-500" x-text="item.body"></p>
                                    <p class="mt-1 text-[11px] text-brand-400" x-text="item.time"></p>
                                </a>
                            </template>
                            @forelse ($recentNotifications as $notification)
                                <a href="{{ route('notifications.open', $notification->id) }}" @class(['block px-4 py-3 hover:bg-brand-50', 'bg-aqua-50/60' => ! $notification->read_at])>
                                    <p class="text-sm font-semibold text-brand-800">{{ $notification->data['title'] }}</p>
                                    <p class="text-xs text-brand-500">{{ $notification->data['body'] }}</p>
                                    <p class="mt-1 text-[11px] text-brand-400">{{ $notification->created_at->diffForHumans() }}</p>
                                </a>
                            @empty
                                <div x-show="! $store.live.fresh.length"><x-empty icon="bell" title="You're all caught up" class="py-8" /></div>
                            @endforelse
                        </div>
                    </div>
                </div>

                {{-- Account menu --}}
                <div class="relative" x-data="{ open: false }" x-on:keydown.escape="open = false">
                    <button type="button" class="flex items-center gap-2 rounded-lg p-1 text-brand-700 hover:bg-brand-50" aria-label="Account menu" :aria-expanded="open" x-on:click="open = ! open">
                        <x-avatar :user="$user" size="sm" />
                        <x-icon name="chevron-down" class="hidden size-4 sm:block" />
                    </button>
                    <div x-show="open" x-cloak x-transition x-on:click.outside="open = false" class="card absolute right-0 mt-2 w-52 p-2 shadow-xl">
                        <a href="{{ route('profile.edit') }}" class="menu-item"><x-icon name="user" class="size-4" /> My profile</a>
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="menu-item w-full"><x-icon name="logout" class="size-4" /> Log out</button></form>
                    </div>
                </div>
            </div>
        </header>

        <main class="print:p-0! px-4 pt-5 pb-28 sm:px-6 sm:pt-6 lg:px-7 lg:pt-5 lg:pb-10">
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

        <footer class="print:hidden! hidden px-4 pb-6 text-xs text-brand-400 sm:px-6 lg:block lg:px-8">
            MetaLink Vision CRM · People &amp; HR module · Smarter CRM. Clearer vision.
        </footer>
    </div>

    {{-- Messages: a round button at the bottom right that opens a small chat box. Phones use the last tab instead. --}}
    @unless (request()->routeIs('messages.*'))
        <button type="button" data-chat-button x-on:click="$dispatch('toggle-chat')" class="fixed right-6 bottom-6 z-20 hidden size-14 items-center justify-center rounded-full bg-brand-800 text-white shadow-xl transition hover:bg-brand-700 focus-visible:ring-2 focus-visible:ring-aqua-400 focus-visible:ring-offset-2 focus-visible:outline-none lg:flex print:hidden!" aria-label="Messages" title="Messages">
            <x-icon name="chat" class="size-7" />
            <x-nav-count count="live:unreadMessages" class="absolute -top-1 -right-1 min-w-5 rounded-full bg-rust-500 px-1 text-center text-xs leading-5 font-bold text-white" />
        </button>

        @include('messages._popup')
    @endunless

    {{-- Phone tab bar --}}
    <nav class="print:hidden fixed inset-x-0 bottom-0 z-30 border-t border-brand-100 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden" aria-label="Quick">
        <div class="grid grid-cols-5">
            @foreach ($tabs as [$label, $route, $icon, $pattern, $count])
                @php $active = request()->routeIs(...(array) $pattern); @endphp
                <a href="{{ route($route) }}" @class(['relative flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium', 'text-aqua-600' => $active, 'text-brand-500' => ! $active]) @if ($route === 'messages.index' && ! $active) data-chat-button x-on:click.prevent="$dispatch('toggle-chat')" @endif @if ($active) aria-current="page" @endif>
                    <x-icon :name="$icon" class="size-6" />
                    {{ $label }}
                    <x-nav-count :count="$count" class="absolute top-1 left-1/2 ml-2 min-w-4 rounded-full bg-rust-500 px-1 text-center text-[10px] leading-4 font-bold text-white" />
                </a>
            @endforeach
        </div>
    </nav>

    {{-- Live notification toasts --}}
    <div class="print:hidden pointer-events-none fixed inset-x-3 top-3 z-[60] flex flex-col items-end gap-2 sm:inset-x-auto sm:right-5 sm:top-5 sm:w-96" aria-live="polite">
        <template x-for="toast in $store.live.toasts" :key="toast.id">
            <a :href="toast.url" x-transition.opacity class="card pointer-events-auto flex w-full items-start gap-3 p-4 shadow-xl">
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-aqua-100 text-aqua-600"><x-icon name="bell" class="size-5" /></span>
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-brand-900" x-text="toast.title"></span>
                    <span class="block text-xs text-brand-600" x-text="toast.body"></span>
                </span>
            </a>
        </template>
    </div>
</body>
</html>
