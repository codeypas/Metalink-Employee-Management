<div class="card card-body">
    <div class="mb-3 flex items-center justify-between">
        <h3 class="card-title">Announcements</h3>
        <a href="{{ route('announcements.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">All</a>
    </div>
    @forelse ($announcements as $announcement)
        <div class="border-b border-brand-50 py-3 last:border-0">
            <p class="flex items-center gap-2 text-sm font-semibold text-brand-900">@if ($announcement->is_pinned)<x-icon name="star" class="size-4 text-rust-500" />@endif {{ $announcement->title }}</p>
            <p class="mt-0.5 line-clamp-2 text-xs text-brand-600">{{ $announcement->body }}</p>
            <p class="mt-1 text-[11px] text-brand-400">{{ $announcement->author?->name }} · {{ $announcement->created_at->diffForHumans() }}</p>
        </div>
    @empty
        <p class="text-sm text-brand-500">No announcements yet.</p>
    @endforelse
</div>
