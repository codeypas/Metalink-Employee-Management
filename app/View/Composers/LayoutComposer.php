<?php

namespace App\View\Composers;

use App\Enums\Role;
use App\Models\Asset;
use App\Models\Expense;
use App\Models\LeaveRequest;
use App\Models\Message;
use App\Models\OnboardingItem;
use App\Models\ShiftSwap;
use App\Models\Ticket;
use App\Models\TimeCorrection;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Shared data for the app shell: badge counts, notifications and clock status.
 */
class LayoutComposer
{
    public function __construct(private AttendanceService $attendance) {}

    public function compose(View $view): void
    {
        $user = auth()->user();

        if (! $user) {
            return;
        }

        $navCounts = ['messages' => $this->unreadMessages($user)];

        if ($user->isManager()) {
            $teamIds = User::query()->managedBy($user)->whereKeyNot($user->id)->pluck('id');

            $navCounts['approvals'] = LeaveRequest::query()->whereIn('user_id', $teamIds)->where('status', 'pending')->count()
                + TimeCorrection::query()->whereIn('user_id', $teamIds)->where('status', 'pending')->count()
                + ($user->canManageShifts() ? ShiftSwap::query()->whereIn('requester_id', $teamIds)->where('status', 'pending')->count() : 0);
            $navCounts['expenses'] = Expense::query()->whereIn('user_id', $teamIds)->where('status', 'pending')->count();
        }

        if ($user->isAdmin()) {
            $navCounts['tickets'] = Ticket::query()->where('status', 'open')->count();
        }

        $view->with([
            'navCounts' => $navCounts,
            'todayAttendance' => $this->attendance->openDay($user) ?? $this->attendance->today($user),
            'unreadCount' => $user->unreadNotifications()->count(),
            'recentNotifications' => $user->notifications()->latest()->limit(8)->get(),
            'hasOnboarding' => $user->role === Role::Employee && OnboardingItem::query()->where('user_id', $user->id)->exists(),
            'hasAssets' => $user->role === Role::Employee && Asset::query()->where('assigned_to', $user->id)->exists(),
        ]);
    }

    private function unreadMessages(User $user): int
    {
        $channels = ['general'];

        if ($user->department_id) {
            $channels[] = "department:{$user->department_id}";
        }

        $reads = DB::table('message_reads')->where('user_id', $user->id)->pluck('read_at', 'channel');

        return Message::query()
            ->where('sender_id', '!=', $user->id)
            ->where(function ($query) use ($channels, $user) {
                $query->whereIn('channel', $channels)
                    ->orWhere('channel', 'like', "dm:{$user->id}-%")
                    ->orWhere('channel', 'like', "dm:%-{$user->id}");
            })
            ->get(['channel', 'created_at'])
            ->filter(fn (Message $message) => ! isset($reads[$message->channel]) || $message->created_at->gt($reads[$message->channel]))
            ->count();
    }
}
