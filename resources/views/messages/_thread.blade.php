{{-- The messages of one conversation and the box to write a new one. Needs the "messenger" or "chatPopup" script. --}}
<div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-4 py-4" x-ref="list">
    <template x-if="! loading && messages.length === 0">
        <div class="flex h-full flex-col items-center justify-center text-center text-brand-500"><p class="font-display font-semibold text-brand-800">No messages yet</p><p class="text-sm">Say hello to get the conversation going.</p></div>
    </template>
    <template x-for="message in messages" :key="message.id">
        <div class="flex gap-3" :class="message.mine && 'flex-row-reverse'">
            <template x-if="message.avatar"><img :src="message.avatar" class="size-8 shrink-0 rounded-full object-cover"></template>
            <template x-if="!message.avatar"><span class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-700 text-xs font-semibold text-white" x-text="message.initials"></span></template>
            <div class="max-w-[75%]" :class="message.mine && 'text-right'">
                <p class="text-xs text-brand-500"><span class="font-semibold text-brand-800" x-text="message.mine ? 'You' : message.sender"></span> · <span x-text="message.time"></span></p>
                <p class="mt-1 inline-block rounded-2xl px-4 py-2 text-left text-sm whitespace-pre-line" :class="[message.mine ? 'rounded-tr-sm bg-brand-800 text-white' : 'rounded-tl-sm bg-brand-100 text-brand-900', message.pending && 'opacity-60']" x-text="message.body"></p>
            </div>
        </div>
    </template>
</div>
<p x-show="error" x-text="error" class="border-t border-rust-100 bg-rust-50 px-4 py-2 text-sm text-rust-700" role="alert"></p>
<form class="flex items-end gap-2 border-t border-brand-100 p-3" x-on:submit.prevent="send()">
    <textarea x-ref="body" x-model="body" maxlength="4000" rows="1" class="input max-h-32 flex-1 resize-none" placeholder="Write a message…" title="Enter to send, Shift+Enter for a new line" x-on:keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); send(); }"></textarea>
    <button class="btn-primary" :disabled="!body.trim()" aria-label="Send message"><x-icon name="send" class="size-4" /></button>
</form>
