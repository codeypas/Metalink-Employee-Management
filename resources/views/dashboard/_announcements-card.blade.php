<div class="card card-body">
    <x-card-heading icon="megaphone" title="Announcements" :href="route('announcements.index')" class="mb-4" />
    @forelse ($announcements as $announcement)
        <div class="border-b border-brand-100 py-3 first:pt-0 last:border-0 last:pb-0">
            <p class="flex items-center gap-2 text-sm font-semibold text-brand-900">@if ($announcement->is_pinned)<x-icon name="star" class="size-4 fill-aqua-200 text-aqua-600" />@endif {{ $announcement->title }}</p>
            <p class="mt-0.5 line-clamp-2 text-xs text-brand-600">{{ $announcement->body }}</p>
            <p class="mt-1 text-[11px] text-brand-500">{{ $announcement->author?->name }} · {{ $announcement->created_at->diffForHumans() }}</p>
        </div>
    @empty
        <div class="flex items-center gap-5 rounded-xl bg-aqua-100 p-5">
            <x-icon name="megaphone" class="size-16 shrink-0 -rotate-12 fill-aqua-200 text-aqua-600" stroke-width="1" />
            <div>
                <p class="font-semibold text-brand-900">Welcome to MetaLink Vision!</p>
                <p class="mt-1 text-sm text-brand-600">Thanks for being part of our team. Let's achieve more together.</p>
            </div>
        </div>
        <p class="mt-5 text-center text-sm text-brand-500">No announcements yet.</p>
    @endforelse
</div>
