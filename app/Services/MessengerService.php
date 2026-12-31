<?php

namespace App\Services;

use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may read which chat channel, unread counts, and the message shape the browser receives.
 *
 * Channels: "general", "department:{id}" and "dm:{lowId}-{highId}".
 */
class MessengerService
{
    public function canRead(User $user, string $channel): bool
    {
        return match (true) {
            $channel === 'general' => true,
            str_starts_with($channel, 'department:') => $user->isAdmin() || (int) substr($channel, 11) === $user->department_id,
            str_starts_with($channel, 'dm:') => in_array((string) $user->id, explode('-', substr($channel, 3)), true),
            default => false,
        };
    }

    /**
     * Unread messages across every channel the user belongs to, in one query.
     */
    public function unreadCount(User $user): int
    {
        return $this->unread($user)->count();
    }

    /**
     * @return Collection<string, int> channel => unread messages
     */
    public function unreadByChannel(User $user): Collection
    {
        return $this->unread($user)->groupBy('messages.channel')->selectRaw('messages.channel, count(*) as total')->pluck('total', 'channel')->map(fn ($total) => (int) $total);
    }

    /**
     * @return Builder<Message>
     */
    private function unread(User $user): Builder
    {
        $channels = ['general'];

        if ($user->department_id) {
            $channels[] = "department:{$user->department_id}";
        }

        return Message::query()
            ->leftJoin('message_reads', fn ($join) => $join->on('message_reads.channel', '=', 'messages.channel')->where('message_reads.user_id', $user->id))
            ->where('messages.sender_id', '!=', $user->id)
            ->where(fn ($query) => $query->whereIn('messages.channel', $channels)
                ->orWhere('messages.channel', 'like', "dm:{$user->id}-%")
                ->orWhere('messages.channel', 'like', "dm:%-{$user->id}"))
            ->where(fn ($query) => $query->whereNull('message_reads.read_at')->orWhereColumn('messages.created_at', '>', 'message_reads.read_at'));
    }

    /**
     * Messages in a channel newer than $afterId, oldest first, ready for the browser.
     *
     * @return Collection<int, array{id: int, channel: string, body: string, mine: bool, sender: string, initials: string, avatar: string|null, time: string}>
     */
    public function since(User $user, string $channel, int $afterId, int $limit = 100): Collection
    {
        return Message::query()
            ->with('sender:id,name,avatar_path')
            ->where('channel', $channel)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (Message $message) => $this->present($message, $user));
    }

    public function markRead(User $user, string $channel): void
    {
        DB::table('message_reads')->upsert(
            [['user_id' => $user->id, 'channel' => $channel, 'read_at' => now()]],
            ['user_id', 'channel'],
            ['read_at'],
        );
    }

    /**
     * @return array{id: int, channel: string, body: string, mine: bool, sender: string, initials: string, avatar: string|null, time: string}
     */
    public function present(Message $message, User $viewer): array
    {
        return [
            'id' => $message->id,
            'channel' => $message->channel,
            'body' => $message->body,
            'mine' => $message->sender_id === $viewer->id,
            'sender' => $message->sender->name,
            'initials' => $message->sender->initials(),
            'avatar' => $message->sender->avatarUrl(),
            'time' => $message->created_at->isToday() ? $message->created_at->format('g:i A') : $message->created_at->format('M j, g:i A'),
        ];
    }
}
