<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('tickets.index', [
            'mine' => Ticket::query()->where('user_id', $user->id)->withCount('replies')->latest()->get(),
            'all' => $user->isAdmin()
                ? Ticket::query()->with('user:id,name,avatar_path', 'assignee:id,name')->withCount('replies')
                    ->when($request->input('status', 'open'), fn ($q, $status) => $status === 'all' ? $q : $q->where('status', $status))
                    ->when($request->input('category'), fn ($q, $category) => $q->where('category', $category))
                    ->latest()->paginate(15)->withQueryString()
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(Ticket::CATEGORIES))],
            'priority' => ['required', 'in:low,medium,high,urgent'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $ticket = Ticket::query()->create([...$data, 'user_id' => $request->user()->id]);

        $admins = User::query()->active()->whereIn('role', ['super_admin', 'hr_admin'])->whereKeyNot($request->user()->id)->get();
        Notification::send($admins, new HrNotification('New helpdesk ticket', "{$request->user()->name}: {$ticket->subject}", route('tickets.show', $ticket), 'lifebuoy'));

        return redirect()->route('tickets.show', $ticket)->with('success', 'Ticket created. The team will reply here.');
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $this->guard($request->user(), $ticket);

        return view('tickets.show', [
            'ticket' => $ticket->load('user', 'assignee', 'replies.user'),
            'admins' => User::query()->active()->whereIn('role', ['super_admin', 'hr_admin'])->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = $request->user();
        $this->guard($user, $ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $ticket->replies()->create(['user_id' => $user->id, 'body' => $data['body']]);

        if ($user->isAdmin() && $ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress', 'assigned_to' => $ticket->assigned_to ?? $user->id]);
        }

        $recipient = $user->id === $ticket->user_id ? $ticket->assignee : $ticket->user;
        $recipient?->notify(new HrNotification('New reply on a ticket', $ticket->subject, route('tickets.show', $ticket), 'lifebuoy'));

        return back()->with('success', 'Reply sent.');
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Ticket::STATUSES))],
            'priority' => ['required', 'in:low,medium,high,urgent'],
            'assigned_to' => ['nullable', 'exists:users,id'],
        ]);

        $ticket->update([...$data, 'resolved_at' => in_array($data['status'], ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null]);

        if ($ticket->wasChanged('status')) {
            $ticket->user->notify(new HrNotification('Ticket '.Ticket::STATUSES[$ticket->status], $ticket->subject, route('tickets.show', $ticket), 'lifebuoy'));
        }

        return back()->with('success', 'Ticket updated.');
    }

    private function guard(User $user, Ticket $ticket): void
    {
        abort_unless($ticket->user_id === $user->id || $user->isAdmin(), 403);
    }
}
