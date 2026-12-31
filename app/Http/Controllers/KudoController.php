<?php

namespace App\Http\Controllers;

use App\Models\Kudo;
use App\Notifications\HrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KudoController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to_user_id' => ['required', 'exists:users,id', Rule::notIn([$request->user()->id])],
            'badge' => ['required', Rule::in(array_keys(Kudo::BADGES))],
            'message' => ['required', 'string', 'max:500'],
        ]);

        $kudo = Kudo::query()->create([...$data, 'from_user_id' => $request->user()->id]);
        $kudo->recipient->notify(new HrNotification('You received kudos!', "{$request->user()->name}: {$kudo->message}", route('performance.index'), 'sparkles'));

        return back()->with('success', "Kudos sent to {$kudo->recipient->name}.");
    }
}
