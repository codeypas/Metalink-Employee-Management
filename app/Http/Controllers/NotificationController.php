<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    /**
     * Opening the notification menu marks everything read.
     */
    public function markAllRead(Request $request): RedirectResponse|Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->noContent() : back();
    }

    /**
     * Mark one notification read and follow its link. Only links inside this app are followed.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $notification->markAsRead();

        $url = (string) ($notification->data['url'] ?? '');
        $host = parse_url($url, PHP_URL_HOST);
        $isInternal = $url !== '' && (($host === null && str_starts_with($url, '/') && ! str_starts_with($url, '//')) || $host === $request->getHost());

        return $isInternal ? redirect()->to($url) : redirect()->route('dashboard');
    }
}
