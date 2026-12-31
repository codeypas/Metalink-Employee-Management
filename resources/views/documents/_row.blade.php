<div class="flex items-center gap-3 px-5 py-3">
    <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-xs font-bold text-brand-700 uppercase">{{ pathinfo($document->original_name, PATHINFO_EXTENSION) ?: 'file' }}</span>
    <div class="min-w-0 flex-1">
        <a href="{{ route('documents.download', $document) }}" class="block truncate font-medium text-brand-900 hover:text-aqua-600">{{ $document->title }}</a>
        <p class="truncate text-xs text-brand-500">
            {{ \App\Models\Document::CATEGORIES[$document->category] ?? $document->category }} · {{ \Illuminate\Support\Number::fileSize($document->size) }} · {{ $document->created_at->format('M j, Y') }}
            @if (! empty($owner) && $document->user) · {{ $document->user->name }}@endif
            @if ($document->expires_on) · <span @class(['font-semibold text-rust-600' => $document->expires_on->lte(today()->addDays(30))])>expires {{ $document->expires_on->format('M j, Y') }}</span>@endif
        </p>
    </div>
    <a href="{{ route('documents.download', $document) }}" class="rounded-lg p-2 text-brand-400 hover:bg-brand-50 hover:text-brand-700" aria-label="Download" title="Download"><x-icon name="download" class="size-4" /></a>
    @if (auth()->user()->isAdmin() || $document->uploaded_by === auth()->id())
        <form method="POST" action="{{ route('documents.destroy', $document) }}" onsubmit="return confirm('Delete this document?')">@csrf @method('DELETE')<button class="rounded-lg p-2 text-brand-400 hover:bg-rust-50 hover:text-rust-600" aria-label="Delete" title="Delete"><x-icon name="trash" class="size-4" /></button></form>
    @endif
</div>
