<div class="table-wrap">
    <table class="table">
        <thead><tr><th>#</th><th>Subject</th>@if ($showRequester)<th>From</th>@endif<th>Category</th><th>Priority</th><th>Status</th><th>Updated</th></tr></thead>
        <tbody>
            @forelse ($tickets as $ticket)
                <tr class="cursor-pointer" onclick="location.href='{{ route('tickets.show', $ticket) }}'">
                    <td class="text-brand-400">#{{ $ticket->id }}</td>
                    <td><a href="{{ route('tickets.show', $ticket) }}" class="font-medium text-brand-900 hover:text-aqua-600">{{ $ticket->subject }}</a>@if ($ticket->replies_count)<span class="ml-1 text-xs text-brand-400">· {{ $ticket->replies_count }} {{ str('reply')->plural($ticket->replies_count) }}</span>@endif</td>
                    @if ($showRequester)<td><span class="flex items-center gap-2"><x-avatar :user="$ticket->user" size="xs" />{{ $ticket->user->name }}</span></td>@endif
                    <td>{{ \App\Models\Ticket::CATEGORIES[$ticket->category] ?? $ticket->category }}</td>
                    <td><x-status :value="$ticket->priority" /></td>
                    <td><x-status :value="$ticket->status" /></td>
                    <td class="text-brand-500">{{ $ticket->updated_at->diffForHumans() }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty icon="lifebuoy" title="No requests" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
