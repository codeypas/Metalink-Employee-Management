<?php

namespace App\Http\Controllers;

use App\Services\MessengerService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * One small request every few seconds keeps every open tab up to date: the notification bell,
 * unread message badges, and new messages in the chat that is open.
 */
class LiveController extends Controller
{
    public function __construct(private MessengerService $messenger) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'since' => ['nullable', 'date'],
            'channel' => ['nullable', 'string', 'max:50'],
            'after' => ['nullable', 'integer', 'min:0'],
        ]);

        $now = CarbonImmutable::now();
        $since = isset($data['since']) ? CarbonImmutable::parse($data['since'])->setTimezone(config('app.timezone')) : $now;

        $messages = [];

        if (! empty($data['channel']) && $this->messenger->canRead($user, $data['channel'])) {
            $messages = $this->messenger->since($user, $data['channel'], (int) ($data['after'] ?? 0));

            if ($messages->isNotEmpty()) {
                $this->messenger->markRead($user, $data['channel']);
            }
        }

        $fresh = $user->notifications()->where('created_at', '>', $since)->latest()->limit(5)->get();

        return response()->json([
            'now' => $now->toIso8601String(),
            'unreadNotifications' => $user->unreadNotifications()->count(),
            'unreadMessages' => $this->messenger->unreadCount($user),
            'notifications' => $fresh->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'title' => $notification->data['title'] ?? '',
                'body' => $notification->data['body'] ?? '',
                'url' => route('notifications.open', $notification->id),
                'time' => $notification->created_at->diffForHumans(),
            ])->values(),
            'messages' => $messages,
        ]);
    }
}
