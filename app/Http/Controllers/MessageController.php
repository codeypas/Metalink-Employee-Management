<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use App\Services\MessengerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function __construct(private MessengerService $messenger) {}

    /**
     * The full Messages page. The small chat box asks for JSON instead: every conversation,
     * or the messages of one conversation when a channel is given.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();

        if ($request->expectsJson() && ! $request->filled('channel')) {
            return response()->json(['conversations' => $this->conversations($user)]);
        }

        $channel = (string) $request->string('channel', 'general');
        $this->guardChannel($user, $channel);

        $messages = Message::query()->with('sender:id,name,avatar_path')->where('channel', $channel)->latest('id')->limit(60)->get()->reverse()->values();
        $this->messenger->markRead($user, $channel);

        $thread = [
            'channelTitle' => $this->channelTitle($user, $channel),
            'messages' => $messages->map(fn (Message $message) => $this->messenger->present($message, $user)),
            'lastId' => $messages->last()?->id ?? 0,
        ];

        return $request->expectsJson()
            ? response()->json($thread)
            : view('messages.index', [...$thread, 'channel' => $channel, 'departments' => $this->departments($user), 'people' => $this->people($user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'string', 'max:50'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $this->guardChannel($request->user(), $data['channel']);
        $message = Message::query()->create([...$data, 'sender_id' => $request->user()->id]);
        $this->messenger->markRead($request->user(), $data['channel']);

        return response()->json(['message' => $this->messenger->present($message->setRelation('sender', $request->user()), $request->user())], 201);
    }

    /**
     * Every conversation this person can open, those with unread messages first.
     *
     * @return Collection<int, array{channel: string, title: string, initials: string, avatar: string|null, unread: int}>
     */
    private function conversations(User $user): Collection
    {
        $unread = $this->messenger->unreadByChannel($user);
        $item = fn (string $channel, string $title, string $initials = '#', ?string $avatar = null) => [
            'channel' => $channel, 'title' => $title, 'initials' => $initials, 'avatar' => $avatar, 'unread' => $unread[$channel] ?? 0,
        ];

        return collect([$item('general', 'general')])
            ->concat($this->departments($user)->map(fn (Department $department) => $item("department:{$department->id}", $department->name)))
            ->concat($this->people($user)->map(fn (User $person) => $item(Message::directChannel($user->id, $person->id), $person->name, $person->initials(), $person->avatarUrl())))
            ->sortByDesc('unread')
            ->values();
    }

    /**
     * @return Collection<int, Department>
     */
    private function departments(User $user): Collection
    {
        return Department::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereKey($user->department_id))
            ->orderBy('name')
            ->get(['id', 'name', 'color']);
    }

    /**
     * @return Collection<int, User>
     */
    private function people(User $user): Collection
    {
        return User::query()->active()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'avatar_path', 'job_title']);
    }

    private function guardChannel(User $user, string $channel): void
    {
        abort_unless($this->messenger->canRead($user, $channel), 403);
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
}
