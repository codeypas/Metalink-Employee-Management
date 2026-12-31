<div class="flex items-center gap-3 px-5 py-3">
    <form method="POST" action="{{ route('onboarding.toggle', $item) }}">
        @csrf @method('PATCH')
        <button @class(['flex size-6 items-center justify-center rounded-full border-2 transition', 'border-emerald-500 bg-emerald-500 text-white' => $item->completed_at, 'border-brand-200 hover:border-emerald-400' => ! $item->completed_at]) title="{{ $item->completed_at ? 'Mark as not done' : 'Mark as done' }}">
            @if ($item->completed_at)<x-icon name="check" class="size-3.5" />@endif
        </button>
    </form>
    <div class="min-w-0 flex-1">
        <p @class(['text-sm', 'text-brand-400 line-through' => $item->completed_at, 'font-medium text-brand-900' => ! $item->completed_at])>{{ $item->title }}</p>
        <p class="text-xs text-brand-500">@if ($item->stage === 'offboarding')<span class="text-rust-600">Offboarding</span> · @endif{{ $item->completed_at ? 'Done '.$item->completed_at->format('M j') : ($item->due_date ? 'Due '.$item->due_date->format('M j') : 'No due date') }}</p>
    </div>
    @if (! empty($removable))
        <form method="POST" action="{{ route('onboarding.destroy', $item) }}">@csrf @method('DELETE')<button class="rounded-lg p-1.5 text-brand-300 hover:bg-rust-50 hover:text-rust-600" aria-label="Remove" title="Remove"><x-icon name="x" class="size-4" /></button></form>
    @endif
</div>
