<x-layouts.app title="Messages">
    <div class="card flex h-[calc(100dvh-12.5rem)] min-h-[24rem] overflow-hidden lg:h-[calc(100vh-9rem)] lg:min-h-[32rem]">
        <aside class="hidden w-72 shrink-0 flex-col border-r border-brand-100 bg-brand-50/50 md:flex" x-data="{ q: '' }">
            <div class="border-b border-brand-100 p-4"><h2 class="font-display text-lg font-semibold text-brand-900">Messages</h2></div>
            <div class="flex-1 overflow-y-auto p-3">
                <p class="px-2 pb-1 text-[11px] font-semibold tracking-wider text-brand-400 uppercase">Channels</p>
                <a href="{{ route('messages.index') }}" @class(['chat-link', 'active' => $channel === 'general'])># general</a>
                @foreach ($departments as $department)
                    <a href="{{ route('messages.index', ['channel' => 'department:'.$department->id]) }}" @class(['chat-link', 'active' => $channel === 'department:'.$department->id])><span class="size-2 rounded-full" style="background: {{ $department->color }}"></span>{{ $department->name }}</a>
                @endforeach
                <p class="mt-4 px-2 pb-1 text-[11px] font-semibold tracking-wider text-brand-400 uppercase">Direct messages</p>
                <input type="search" x-model="q" placeholder="Find someone…" class="input mb-2 py-1.5 text-sm">
                @foreach ($people as $person)
                    @php $dm = \App\Models\Message::directChannel(auth()->id(), $person->id); @endphp
                    <a href="{{ route('messages.index', ['channel' => $dm]) }}" x-show="'{{ strtolower($person->name) }}'.includes(q.toLowerCase())" @class(['chat-link', 'active' => $channel === $dm])><x-avatar :user="$person" size="xs" /><span class="truncate">{{ $person->name }}</span></a>
                @endforeach
            </div>
        </aside>

        <section class="flex min-w-0 flex-1 flex-col"
                 x-data="messenger({ messages: {{ Js::from($messages) }}, lastId: {{ $lastId }}, channel: {{ Js::from($channel) }}, sendUrl: {{ Js::from(route('messages.store')) }}, me: {{ Js::from(['initials' => auth()->user()->initials(), 'avatar' => auth()->user()->avatarUrl()]) }} })">
            <header class="card-header gap-3">
                <h3 class="font-display hidden font-semibold text-brand-900 md:block">{{ $channelTitle }}</h3>
                <select class="input w-full md:hidden" aria-label="Choose a conversation" onchange="location.href = this.value">
                    <option value="{{ route('messages.index') }}"># general</option>
                    @foreach ($departments as $department)<option value="{{ route('messages.index', ['channel' => 'department:'.$department->id]) }}" @selected($channel === 'department:'.$department->id)># {{ $department->name }}</option>@endforeach
                    @foreach ($people as $person)@php $dm = \App\Models\Message::directChannel(auth()->id(), $person->id); @endphp<option value="{{ route('messages.index', ['channel' => $dm]) }}" @selected($channel === $dm)>{{ $person->name }}</option>@endforeach
                </select>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4" x-ref="list">
                <template x-if="messages.length === 0">
                    <div class="flex h-full flex-col items-center justify-center text-center text-brand-500"><p class="font-display font-semibold text-brand-800">No messages yet</p><p class="text-sm">Say hello to get the conversation going.</p></div>
                </template>
                <template x-for="message in messages" :key="message.id">
                    <div class="flex gap-3" :class="message.mine && 'flex-row-reverse'">
                        <template x-if="message.avatar"><img :src="message.avatar" class="size-8 shrink-0 rounded-full object-cover"></template>
                        <template x-if="!message.avatar"><span class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-700 text-xs font-semibold text-white" x-text="message.initials"></span></template>
                        <div class="max-w-[75%]" :class="message.mine && 'text-right'">
                            <p class="text-xs text-brand-500"><span class="font-semibold text-brand-800" x-text="message.mine ? 'You' : message.sender"></span> · <span x-text="message.time"></span></p>
                            <p class="mt-1 inline-block rounded-2xl px-4 py-2 text-left text-sm whitespace-pre-line" :class="[message.mine ? 'rounded-tr-sm bg-rust-500 text-white' : 'rounded-tl-sm bg-brand-100 text-brand-900', message.pending && 'opacity-60']" x-text="message.body"></p>
                        </div>
                    </div>
                </template>
            </div>
            <p x-show="error" x-text="error" class="border-t border-rust-100 bg-rust-50 px-4 py-2 text-sm text-rust-700" role="alert"></p>
            <form class="flex items-end gap-3 border-t border-brand-100 p-3 sm:p-4" x-on:submit.prevent="send()">
                <textarea x-model="body" rows="1" class="input max-h-32 flex-1 resize-none" placeholder="Write a message…" title="Enter to send, Shift+Enter for a new line" x-on:keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); send(); }"></textarea>
                <button class="btn-primary" :disabled="!body.trim()" aria-label="Send message"><x-icon name="send" class="size-4" /><span class="hidden sm:inline">Send</span></button>
            </form>
        </section>
    </div>
</x-layouts.app>
