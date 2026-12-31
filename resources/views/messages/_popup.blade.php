{{-- The small chat box: opens from the Messages button, closes on a click anywhere else or with Escape. --}}
<div x-data="chatPopup({{ Js::from(['url' => route('messages.index'), 'sendUrl' => route('messages.store'), 'me' => ['initials' => auth()->user()->initials(), 'avatar' => auth()->user()->avatarUrl()]]) }})"
     x-on:toggle-chat.window="toggle()" x-on:open-chat.window="show($event.detail)" x-on:keydown.escape.window="hide()" class="print:hidden">
    <section x-show="isOpen" x-cloak x-transition.origin.bottom.right x-on:click.outside="if (! $event.target.closest('[data-chat-button]')) hide()"
             class="card fixed inset-x-3 bottom-20 z-40 flex h-[60dvh] flex-col overflow-hidden shadow-2xl sm:left-auto sm:w-88 lg:right-6 lg:bottom-24 lg:h-[28rem] lg:max-h-[calc(100dvh-11rem)]" role="dialog" aria-label="Messages">
        <header class="flex items-center gap-2 bg-brand-800 px-3 py-2.5 text-white">
            <button type="button" x-show="channel" x-on:click="showList()" class="rounded-lg p-1 hover:bg-white/15" aria-label="Back to all conversations"><x-icon name="chevron-left" class="size-5" /></button>
            <h2 class="min-w-0 flex-1 truncate px-1 text-sm font-semibold" x-text="channel ? title : 'Messages'"></h2>
            <a :href="channel ? `${pageUrl}?channel=${encodeURIComponent(channel)}` : pageUrl" class="rounded-lg p-1 hover:bg-white/15" aria-label="Open full page" title="Open full page"><x-icon name="expand" class="size-4" /></a>
            <button type="button" x-on:click="hide()" class="rounded-lg p-1 hover:bg-white/15" aria-label="Close"><x-icon name="x" class="size-5" /></button>
        </header>

        {{-- All conversations --}}
        <div x-show="! channel" class="flex min-h-0 flex-1 flex-col">
            <div class="p-3 pb-2"><input type="search" x-model="filter" placeholder="Find a person or channel…" aria-label="Find a person or channel" class="input"></div>
            <div class="flex-1 overflow-y-auto overscroll-contain px-2 pb-2">
                <template x-for="item in matches()" :key="item.channel">
                    <button type="button" x-on:click="openConversation(item.channel)" class="flex w-full items-center gap-3 rounded-lg px-2 py-2 text-left text-sm font-medium text-brand-900 hover:bg-brand-50">
                        <template x-if="item.avatar"><img :src="item.avatar" alt="" class="size-8 shrink-0 rounded-full object-cover"></template>
                        <template x-if="! item.avatar"><span class="icon-tile size-8 text-xs font-semibold" x-text="item.initials"></span></template>
                        <span class="min-w-0 flex-1 truncate" x-text="item.title"></span>
                        <span x-show="item.unread" x-text="item.unread" class="min-w-5 rounded-full bg-rust-500 px-1 text-center text-xs leading-5 font-bold text-white"></span>
                    </button>
                </template>
                <p x-show="! matches().length" class="px-2 py-3 text-sm text-brand-500" x-text="listMessage"></p>
            </div>
        </div>

        {{-- One conversation --}}
        <div x-show="channel" class="flex min-h-0 flex-1 flex-col">
            @include('messages._thread')
        </div>
    </section>
</div>
