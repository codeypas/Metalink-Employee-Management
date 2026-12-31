<x-layouts.app title="Announcements">
    <x-page-header title="Announcements" subtitle="Company news and department updates.">
        @if (auth()->user()->isManager())
            <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'new-announcement')"><x-icon name="megaphone" class="size-4" /> New announcement</button>
        @endif
    </x-page-header>

    <div class="mx-auto max-w-3xl space-y-4">
        @forelse ($announcements as $announcement)
            <article @class(['card card-body', 'ring-2 ring-rust-200' => $announcement->is_pinned])>
                <div class="flex items-start gap-3">
                    @if ($announcement->author)<x-avatar :user="$announcement->author" />@endif
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-display text-lg font-semibold text-brand-900">{{ $announcement->title }}</h3>
                            @if ($announcement->is_pinned)<x-badge tone="rust">Pinned</x-badge>@endif
                            @if ($announcement->department)<span class="badge text-white" style="background: {{ $announcement->department->color }}">{{ $announcement->department->name }}</span>@else<x-badge tone="teal">Everyone</x-badge>@endif
                        </div>
                        <p class="text-xs text-brand-500">{{ $announcement->author?->name ?? 'MetaLink' }} · {{ $announcement->created_at->format('M j, Y g:i A') }}</p>
                        <div class="mt-3 text-sm leading-relaxed whitespace-pre-line text-brand-700">{{ $announcement->body }}</div>
                    </div>
                    @if (auth()->user()->isAdmin() || auth()->id() === $announcement->author_id)
                        <form method="POST" action="{{ route('announcements.destroy', $announcement) }}" onsubmit="return confirm('Delete this announcement?')">@csrf @method('DELETE')<button class="rounded-lg p-1.5 text-brand-400 hover:bg-rust-50 hover:text-rust-600" aria-label="Delete" title="Delete"><x-icon name="trash" class="size-4" /></button></form>
                    @endif
                </div>
            </article>
        @empty
            <div class="card"><x-empty icon="megaphone" title="No announcements yet" /></div>
        @endforelse
        {{ $announcements->links() }}
    </div>

    @if (auth()->user()->isManager())
        <x-modal name="new-announcement" title="New announcement" width="max-w-2xl">
            <form method="POST" action="{{ route('announcements.store') }}" class="space-y-4">
                @csrf
                <x-input label="Title" name="title" required />
                <x-textarea label="Message" name="body" rows="6" required />
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-select label="Audience" name="department_id" :options="$departments" :placeholder="auth()->user()->isAdmin() ? 'Everyone' : null" />
                    <label class="flex items-center gap-2 self-end pb-2 text-sm text-brand-700"><input type="checkbox" name="is_pinned" value="1" class="rounded border-brand-300 text-rust-500"> Pin to the top</label>
                </div>
                <p class="text-xs text-brand-500">Everyone in the audience gets a notification.</p>
                <div class="flex justify-end"><button class="btn-primary">Publish</button></div>
            </form>
        </x-modal>
    @endif
</x-layouts.app>
