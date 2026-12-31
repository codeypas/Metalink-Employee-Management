<x-layouts.app :title="$ticket->subject">
    <x-page-header :title="'#'.$ticket->id.' · '.$ticket->subject" :subtitle="(\App\Models\Ticket::CATEGORIES[$ticket->category] ?? $ticket->category).' · opened '.$ticket->created_at->diffForHumans()">
        <a href="{{ route('tickets.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Helpdesk</a>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            @foreach ([$ticket, ...$ticket->replies] as $entry)
                @php $author = $entry->user; $isStaff = $author->isAdmin() && $author->id !== $ticket->user_id; @endphp
                <div class="flex gap-3">
                    <x-avatar :user="$author" />
                    <div @class(['card card-body flex-1', 'border-aqua-200 bg-aqua-50/40' => $isStaff])>
                        <p class="text-xs"><span class="font-semibold text-brand-900">{{ $author->name }}</span> @if ($isStaff)<x-badge tone="aqua">Support</x-badge>@endif <span class="text-brand-400">· {{ $entry->created_at->format('M j, g:i A') }}</span></p>
                        <p class="mt-2 text-sm whitespace-pre-line text-brand-700">{{ $entry->body }}</p>
                    </div>
                </div>
            @endforeach

            @unless ($ticket->status === 'closed')
                <form method="POST" action="{{ route('tickets.reply', $ticket) }}" class="card card-body">
                    @csrf
                    <x-textarea label="Reply" name="body" rows="3" required />
                    <div class="mt-3 flex justify-end"><button class="btn-primary">Send reply</button></div>
                </form>
            @endunless
        </div>

        <div class="space-y-4">
            <div class="card card-body space-y-3 text-sm">
                <div class="flex justify-between"><span class="text-brand-500">Status</span><x-status :value="$ticket->status" /></div>
                <div class="flex justify-between"><span class="text-brand-500">Priority</span><x-status :value="$ticket->priority" /></div>
                <div class="flex justify-between"><span class="text-brand-500">Requested by</span><span class="font-medium">{{ $ticket->user->name }}</span></div>
                <div class="flex justify-between"><span class="text-brand-500">Assigned to</span><span class="font-medium">{{ $ticket->assignee?->name ?? 'Unassigned' }}</span></div>
                @if ($ticket->resolved_at)<div class="flex justify-between"><span class="text-brand-500">Resolved</span><span class="font-medium">{{ $ticket->resolved_at->format('M j, g:i A') }}</span></div>@endif
            </div>
            @if (auth()->user()->isAdmin())
                <form method="POST" action="{{ route('tickets.update', $ticket) }}" class="card card-body space-y-4">
                    @csrf @method('PATCH')
                    <h3 class="card-title">Manage</h3>
                    <x-select label="Status" name="status" :options="\App\Models\Ticket::STATUSES" :selected="$ticket->status" />
                    <x-select label="Priority" name="priority" :options="['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent']" :selected="$ticket->priority" />
                    <x-select label="Assign to" name="assigned_to" :options="$admins" :selected="$ticket->assigned_to" placeholder="Unassigned" />
                    <button class="btn-teal w-full">Update</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.app>
