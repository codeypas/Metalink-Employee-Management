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
            @include('messages._thread')
        </section>
    </div>
</x-layouts.app>
