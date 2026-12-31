<?php

namespace App\Http\Controllers;

use App\Models\OnboardingItem;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('onboarding.index', [
            'items' => OnboardingItem::query()->where('user_id', $user->id)->orderBy('completed_at')->orderBy('due_date')->get(),
            'hires' => $user->isAdmin()
                ? User::query()->active()
                    ->where(fn ($q) => $q->whereDate('join_date', '>=', today()->subDays(90))->orWhereHas('onboardingItems', fn ($items) => $items->whereNull('completed_at')))
                    ->with('department:id,name', 'onboardingItems')
                    ->orderByDesc('join_date')
                    ->get()
                : collect(),
            'people' => $user->isAdmin() ? User::query()->active()->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function toggle(Request $request, OnboardingItem $item): RedirectResponse
    {
        abort_unless($item->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $item->update(['completed_at' => $item->completed_at ? null : now()]);

        return back();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'stage' => ['required', 'in:onboarding,offboarding'],
            'due_date' => ['nullable', 'date'],
        ]);

        $item = OnboardingItem::query()->create([...$data, 'assigned_by' => $request->user()->id]);
        $item->user->notify(new HrNotification('New checklist item', $item->title, route('onboarding.index'), 'academic'));

        return back()->with('success', 'Checklist item added.');
    }

    public function assignChecklist(Request $request, User $person): RedirectResponse
    {
        foreach (OnboardingItem::DEFAULT_CHECKLIST as $index => $title) {
            $person->onboardingItems()->firstOrCreate(['title' => $title], [
                'assigned_by' => $request->user()->id,
                'due_date' => today()->addDays(min(14, $index + 1)),
            ]);
        }

        $person->notify(new HrNotification('Welcome aboard!', 'Your onboarding checklist is ready.', route('onboarding.index'), 'academic'));

        return back()->with('success', "Onboarding checklist assigned to {$person->name}.");
    }

    public function destroy(OnboardingItem $item): RedirectResponse
    {
        $item->delete();

        return back()->with('success', 'Checklist item removed.');
    }
}
