<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $mine = Expense::query()->where('user_id', $user->id)->latest('spent_on')->get();

        return view('expenses.index', [
            'mine' => $mine,
            'summary' => [
                'pending' => $mine->where('status', 'pending')->sum('amount'),
                'approved' => $mine->where('status', 'approved')->where('spent_on', '>=', now()->startOfYear())->sum('amount'),
            ],
            'team' => $user->isManager()
                ? Expense::query()->with('user:id,name,avatar_path')
                    ->whereIn('user_id', User::query()->managedBy($user)->whereKeyNot($user->id)->pluck('id'))
                    ->when($request->input('status', 'pending'), fn ($q, $status) => $status === 'all' ? $q : $q->where('status', $status))
                    ->latest('spent_on')->paginate(15)->withQueryString()
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:1000'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        if ($request->hasFile('receipt')) {
            $data['receipt_path'] = $request->file('receipt')->store('receipts');
        }

        unset($data['receipt']);
        $expense = Expense::query()->create([...$data, 'user_id' => $user->id]);

        $user->approvers()->each(fn (User $approver) => $approver->notify(new HrNotification('New expense claim', "{$user->name} claimed {$expense->amount} for {$expense->title}.", route('expenses.index'), 'receipt')));

        return back()->with('success', 'Expense submitted for approval.');
    }

    public function decide(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($request->user()->canManage($expense->user), 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:500']]);

        if ($expense->status !== 'pending') {
            throw ValidationException::withMessages(['expense' => 'This claim was already decided.']);
        }

        $expense->update([
            'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
            'approver_id' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['note'] ?? null,
        ]);

        ActivityLog::record("expense.{$expense->status}", $expense);
        $expense->user->notify(new HrNotification("Expense {$expense->status}", "{$expense->title} ({$expense->amount}) was {$expense->status}.", route('expenses.index'), 'receipt'));

        return back()->with('success', "Expense {$expense->status}.");
    }

    public function receipt(Request $request, Expense $expense): StreamedResponse
    {
        $user = $request->user();
        abort_unless($expense->receipt_path && ($expense->user_id === $user->id || $user->canManage($expense->user)), 403);

        return Storage::download($expense->receipt_path);
    }
}
