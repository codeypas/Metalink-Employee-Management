<x-layouts.app title="Expenses">
    @php $currency = \App\Models\Setting::get('currency'); @endphp
    <x-page-header title="Expenses" subtitle="Claim work costs back. Your manager approves them.">
        <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'new-expense')"><x-icon name="plus" class="size-4" /> New claim</button>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <x-stat label="Awaiting approval" :value="$currency.' '.number_format($summary['pending'], 2)" icon="receipt" tone="amber" />
        <x-stat label="Approved this year" :value="$currency.' '.number_format($summary['approved'], 2)" icon="check" tone="green" />
    </div>

    @if ($team)
        <div class="card mb-6">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-brand-100 px-5 py-4">
                <h3 class="card-title">Team claims</h3>
                <div class="flex rounded-xl border border-brand-100 bg-white p-1">
                    @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $value => $label)
                        <a href="{{ route('expenses.index', ['status' => $value]) }}" @class(['tab', 'active' => request('status', 'pending') === $value])>{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Employee</th><th>Claim</th><th>Date</th><th class="text-right">Amount</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($team as $expense)
                            <tr>
                                <td><span class="flex items-center gap-2"><x-avatar :user="$expense->user" size="xs" />{{ $expense->user->name }}</span></td>
                                <td><p class="font-medium text-brand-900">{{ $expense->title }}</p><p class="text-xs text-brand-500">{{ \App\Models\Expense::CATEGORIES[$expense->category] ?? $expense->category }}@if ($expense->receipt_path) · <a href="{{ route('expenses.receipt', $expense) }}" class="text-aqua-600 hover:underline">Receipt</a>@endif</p></td>
                                <td>{{ $expense->spent_on->format('M j') }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ number_format($expense->amount, 2) }}</td>
                                <td><x-status :value="$expense->status" /></td>
                                <td class="text-right">
                                    @if ($expense->status === 'pending')
                                        <form method="POST" action="{{ route('expenses.decide', $expense) }}" class="flex justify-end gap-1">@csrf
                                            <button name="decision" value="reject" class="btn-danger btn-sm" title="Reject"><x-icon name="x" class="size-4" /></button>
                                            <button name="decision" value="approve" class="btn-primary btn-sm" title="Approve"><x-icon name="check" class="size-4" /></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty icon="receipt" title="No claims here" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3">{{ $team->links() }}</div>
        </div>
    @endif

    <div class="card">
        <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">My claims</h3></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Claim</th><th>Category</th><th>Date</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($mine as $expense)
                        <tr>
                            <td><p class="font-medium text-brand-900">{{ $expense->title }}</p>@if ($expense->decision_note)<p class="text-xs text-brand-500">“{{ $expense->decision_note }}”</p>@endif</td>
                            <td>{{ \App\Models\Expense::CATEGORIES[$expense->category] ?? $expense->category }}</td>
                            <td>{{ $expense->spent_on->format('M j, Y') }}</td>
                            <td class="text-right font-semibold tabular-nums">{{ $currency }} {{ number_format($expense->amount, 2) }}</td>
                            <td><x-status :value="$expense->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty icon="receipt" title="No claims yet" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-modal name="new-expense" title="New expense claim">
        <form method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <x-input label="What was it for?" name="title" required placeholder="Taxi to client office" />
            <div class="grid grid-cols-2 gap-3">
                <x-select label="Category" name="category" :options="\App\Models\Expense::CATEGORIES" />
                <x-input label="Amount ({{ $currency }})" name="amount" type="number" step="0.01" min="0.01" required />
            </div>
            <x-input label="Date" name="spent_on" type="date" :value="today()->toDateString()" max="{{ today()->toDateString() }}" required />
            <x-textarea label="Notes" name="description" rows="2" />
            <div><label class="label">Receipt</label><input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm text-brand-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-brand-800"></div>
            <div class="flex justify-end"><button class="btn-primary">Submit claim</button></div>
        </form>
    </x-modal>
</x-layouts.app>
