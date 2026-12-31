<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use App\Services\MessengerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function __construct(private MessengerService $messenger) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $channel = $request->input('channel', 'general');
        $this->guardChannel($user, $channel);

        $messages = Message::query()->with('sender:id,name,avatar_path')->where('channel', $channel)->latest('id')->limit(60)->get()->reverse()->values();
        $this->messenger->markRead($user, $channel);

        $departments = Department::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereKey($user->department_id))
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        return view('messages.index', [
            'channel' => $channel,
            'channelTitle' => $this->channelTitle($user, $channel),
            'departments' => $departments,
            'people' => User::query()->active()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name', 'avatar_path', 'job_title']),
            'messages' => $messages->map(fn (Message $message) => $this->messenger->present($message, $user)),
            'lastId' => $messages->last()?->id ?? 0,
        ]);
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
