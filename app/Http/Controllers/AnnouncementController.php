<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('announcements.index', [
            'announcements' => Announcement::query()->visibleTo($user)->with('author:id,name,avatar_path,job_title', 'department:id,name,color')->orderByDesc('is_pinned')->latest()->paginate(10),
            'departments' => Department::query()->when(! $user->isAdmin(), fn ($q) => $q->whereKey($user->department_id))->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        if (! $user->isAdmin()) {
            $data['department_id'] = $user->department_id;
        }

        $announcement = Announcement::query()->create([...$data, 'author_id' => $user->id, 'is_pinned' => $request->boolean('is_pinned')]);

        $recipients = User::query()->active()->whereKeyNot($user->id)
            ->when($announcement->department_id, fn ($q, $id) => $q->where('department_id', $id))
            ->get();
        Notification::send($recipients, new HrNotification('New announcement', $announcement->title, route('announcements.index'), 'megaphone'));

        return back()->with('success', 'Announcement posted.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $announcement->author_id === $request->user()->id, 403);
        $announcement->delete();

        return back()->with('success', 'Announcement removed.');
    }
}
