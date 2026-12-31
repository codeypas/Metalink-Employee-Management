<x-layouts.app title="Home">
    <x-page-header :title="'Good '.(now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening')).', '.$user->firstName()" subtitle="Here's your day at a glance.">
        <a href="{{ route('leave.create') }}" class="btn-secondary"><x-icon name="briefcase" class="size-4" /> Request time off</a>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <div class="grid gap-6 lg:grid-cols-2">
                @include('partials.clock-card')
                @include('dashboard._month')
            </div>

            @include('dashboard._tasks', ['tasks' => $myTasks])
            @include('dashboard._projects', ['projects' => $myProjects])
        </div>

        <div class="space-y-6">
            @include('dashboard._week-pay')
            @include('dashboard._shifts')
            @include('dashboard._balances')
            @include('dashboard._announcements')
            @include('dashboard._kudos')
        </div>
    </div>
</x-layouts.app>
