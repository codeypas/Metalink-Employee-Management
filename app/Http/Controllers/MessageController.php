<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $channel = $request->input('channel', 'general');
        $this->guardChannel($user, $channel);

        $messages = Message::query()->with('sender:id,name,avatar_path')->where('channel', $channel)->latest('id')->limit(60)->get()->reverse()->values();
        $this->markRead($user, $channel);

        $departments = Department::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereKey($user->department_id))
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        return view('messages.index', [
            'channel' => $channel,
            'channelTitle' => $this->channelTitle($user, $channel),
            'departments' => $departments,
            'people' => User::query()->active()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'avatar_path', 'job_title']),
            'messages' => $messages->map(fn (Message $message) => $this->present($message, $user)),
            'lastId' => $messages->last()?->id ?? 0,
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        $user = $request->user();
        $channel = (string) $request->input('channel', 'general');
        $this->guardChannel($user, $channel);

        $messages = Message::query()->with('sender:id,name,avatar_path')->where('channel', $channel)->where('id', '>', $request->integer('after'))->orderBy('id')->limit(100)->get();

        if ($messages->isNotEmpty()) {
            $this->markRead($user, $channel);
        }

        return response()->json(['messages' => $messages->map(fn (Message $message) => $this->present($message, $user))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'string', 'max:50'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $this->guardChannel($request->user(), $data['channel']);
        $message = Message::query()->create([...$data, 'sender_id' => $request->user()->id]);

        return response()->json(['id' => $message->id], 201);
    }

    /**
     * @return array{id: int, body: string, mine: bool, sender: string, initials: string, avatar: string|null, time: string}
     */
    private function present(Message $message, User $viewer): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'mine' => $message->sender_id === $viewer->id,
            'sender' => $message->sender->name,
            'initials' => $message->sender->initials(),
            'avatar' => $message->sender->avatarUrl(),
            'time' => $message->created_at->isToday() ? $message->created_at->format('g:i A') : $message->created_at->format('M j, g:i A'),
        ];
    }

    private function guardChannel(User $user, string $channel): void
    {
        $allowed = match (true) {
            $channel === 'general' => true,
            str_starts_with($channel, 'department:') => $user->isAdmin() || (int) substr($channel, 11) === $user->department_id,
            str_starts_with($channel, 'dm:') => in_array((string) $user->id, explode('-', substr($channel, 3)), true),
            default => false,
        };

        abort_unless($allowed, 403);
    }

    private function channelTitle(User $user, string $channel): string
    {
        if ($channel === 'general') {
            return '# general';
        }

        if (str_starts_with($channel, 'department:')) {
            return '# '.(Department::query()->find((int) substr($channel, 11))?->name ?? 'department');
        }

        $otherId = collect(explode('-', substr($channel, 3)))->first(fn (string $id) => (int) $id !== $user->id);

        return User::query()->find($otherId)?->name ?? 'Direct message';
    }

    private function markRead(User $user, string $channel): void
    {
        DB::table('message_reads')->upsert(
            [['user_id' => $user->id, 'channel' => $channel, 'read_at' => now()]],
            ['user_id', 'channel'],
            ['read_at'],
        );
    }
}
