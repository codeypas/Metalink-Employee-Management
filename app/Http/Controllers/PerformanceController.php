<?php

namespace App\Http\Controllers;

use App\Models\Kudo;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Notifications\HrNotification;
use App\Services\PerformanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PerformanceController extends Controller
{
    public function __construct(private PerformanceService $performance) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $month = CarbonImmutable::parse($request->input('month', now()->format('Y-m')).'-01');

        $leaderboard = collect();
        if ($user->isManager()) {
            $leaderboard = User::query()->managedBy($user)->active()->with('department:id,name,color')->orderBy('name')->get()
                ->map(fn (User $member) => [
                    'user' => $member,
                    'score' => Cache::remember("score:{$member->id}:{$month->format('Y-m')}", now()->addMinutes(10), fn () => $this->performance->monthlyScore($member, $month)),
                ])
                ->sortByDesc('score.total')
                ->values();
        }

        return view('performance.index', [
            'month' => $month,
            'score' => $this->performance->monthlyScore($user, $month),
            'reviews' => PerformanceReview::query()->with('reviewer:id,name')->where('user_id', $user->id)->latest()->limit(5)->get(),
            'kudos' => Kudo::query()->with('sender:id,name,avatar_path', 'recipient:id,name,avatar_path')->latest()->limit(12)->get(),
            'leaderboard' => $leaderboard,
            'people' => User::query()->active()->whereKeyNot($user->id)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, User $person): View
    {
        $viewer = $request->user();
        abort_unless($viewer->is($person) || $viewer->canManage($person), 403);

        $history = collect(range(5, 0))->map(function (int $monthsAgo) use ($person) {
            $month = CarbonImmutable::now()->subMonthsNoOverflow($monthsAgo)->startOfMonth();

            return ['label' => $month->format('M'), 'total' => $this->performance->monthlyScore($person, $month)['total']];
        });

        return view('performance.show', [
            'person' => $person->load('department'),
            'score' => $this->performance->monthlyScore($person),
            'history' => $history,
            'reviews' => PerformanceReview::query()->with('reviewer:id,name')->where('user_id', $person->id)->latest()->get(),
            'canReview' => $viewer->canManage($person),
        ]);
    }

    public function storeReview(Request $request, User $person): RedirectResponse
    {
        abort_unless($request->user()->canManage($person), 403);

        $data = $request->validate([
            'period' => ['required', 'string', 'max:50'],
            'quality' => ['required', 'integer', 'between:1,5'],
            'productivity' => ['required', 'integer', 'between:1,5'],
            'teamwork' => ['required', 'integer', 'between:1,5'],
            'initiative' => ['required', 'integer', 'between:1,5'],
            'strengths' => ['nullable', 'string', 'max:3000'],
            'improvements' => ['nullable', 'string', 'max:3000'],
            'goals' => ['nullable', 'string', 'max:3000'],
        ]);

        $overall = round(($data['quality'] + $data['productivity'] + $data['teamwork'] + $data['initiative']) / 4, 1);
        PerformanceReview::query()->create([...$data, 'user_id' => $person->id, 'reviewer_id' => $request->user()->id, 'overall' => $overall]);
        Cache::forget("score:{$person->id}:".now()->format('Y-m'));

        $person->notify(new HrNotification('New performance review', "{$request->user()->name} shared your {$data['period']} review.", route('performance.show', $person), 'star'));

        return back()->with('success', 'Review saved and shared with the employee.');
    }

    public function acknowledge(Request $request, PerformanceReview $review): RedirectResponse
    {
        abort_unless($review->user_id === $request->user()->id, 403);
        $review->update(['acknowledged_at' => now(), 'status' => 'acknowledged']);

        return back()->with('success', 'Review acknowledged.');
    }
}
