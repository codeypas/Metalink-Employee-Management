@props(['name', 'title', 'width' => 'max-w-lg'])
<div class="contents" x-data="{ open: false }" x-on:open-modal.window="if ($event.detail === '{{ $name }}') open = true" x-on:close-modal.window="open = false" x-on:keydown.escape.window="open = false" x-cloak>
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-50 bg-brand-950/50 backdrop-blur-sm" x-on:click="open = false"></div>
    <div x-show="open" x-transition class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:items-center">
        <div class="card {{ $width }} w-full" x-on:click.outside="open = false">
            <div class="card-header">
                <h3 class="card-title">{{ $title }}</h3>
                <button type="button" class="rounded-lg p-1 text-brand-400 hover:bg-brand-50 hover:text-brand-700" x-on:click="open = false" aria-label="Close"><x-icon name="x" /></button>
            </div>
            <div class="p-5">{{ $slot }}</div>
        </div>
    </div>
</div>
