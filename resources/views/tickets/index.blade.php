<x-layouts.app title="Helpdesk">
    <x-page-header title="Helpdesk" subtitle="Ask HR, IT, payroll or facilities. We'll reply right here.">
        <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'new-ticket')"><x-icon name="plus" class="size-4" /> New request</button>
    </x-page-header>

    @if ($all)
        <div class="card mb-6">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-brand-100 px-5 py-4">
                <h3 class="card-title">All requests</h3>
                <form method="GET" class="flex gap-2">
                    <x-select name="status" :options="[...\App\Models\Ticket::STATUSES, 'all' => 'All']" :selected="request('status', 'open')" onchange="this.form.submit()" />
                    <x-select name="category" :options="\App\Models\Ticket::CATEGORIES" :selected="request('category')" placeholder="All categories" onchange="this.form.submit()" />
                </form>
            </div>
            @include('tickets._table', ['tickets' => $all, 'showRequester' => true])
            <div class="px-5 py-3">{{ $all->links() }}</div>
        </div>
    @endif

    <div class="card">
        <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">My requests</h3></div>
        @include('tickets._table', ['tickets' => $mine, 'showRequester' => false])
    </div>

    <x-modal name="new-ticket" title="New helpdesk request">
        <form method="POST" action="{{ route('tickets.store') }}" class="space-y-4">
            @csrf
            <x-input label="Subject" name="subject" required />
            <div class="grid grid-cols-2 gap-3">
                <x-select label="Category" name="category" :options="\App\Models\Ticket::CATEGORIES" />
                <x-select label="Priority" name="priority" :options="['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent']" selected="medium" />
            </div>
            <x-textarea label="Describe the issue" name="body" rows="5" required />
            <div class="flex justify-end"><button class="btn-primary">Send request</button></div>
        </form>
    </x-modal>
</x-layouts.app>
