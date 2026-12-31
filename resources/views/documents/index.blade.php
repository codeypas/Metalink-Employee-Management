<x-layouts.app title="Documents">
    <x-page-header title="Documents" subtitle="Company policies, your personal files and employee records.">
        <button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'upload')"><x-icon name="plus" class="size-4" /> Upload</button>
    </x-page-header>

    @if ($expiring->isNotEmpty())
        <div class="card card-body mb-6 border-amber-200 bg-amber-50">
            <p class="font-semibold text-amber-800"><x-icon name="warning" class="inline size-4" /> {{ $expiring->count() }} document(s) expire within 30 days</p>
            <p class="mt-1 text-sm text-amber-800">@foreach ($expiring as $document){{ $document->title }} ({{ $document->user?->name ?? 'Company' }}, {{ $document->expires_on->format('M j') }})@if (! $loop->last) · @endif @endforeach</p>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-2">
        @foreach (['Company documents' => $company, 'My documents' => $mine] as $heading => $list)
            <div class="card">
                <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">{{ $heading }}</h3></div>
                <div class="divide-y divide-brand-50">
                    @forelse ($list as $document)
                        @include('documents._row', ['document' => $document])
                    @empty
                        <x-empty icon="clip" title="No documents yet" />
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

    @if ($employeeDocs)
        <div class="card mt-6">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-brand-100 px-5 py-4">
                <h3 class="card-title">Employee records</h3>
                <form method="GET"><x-select name="user" :options="$people" :selected="request('user')" placeholder="All employees" onchange="this.form.submit()" /></form>
            </div>
            <div class="divide-y divide-brand-50">
                @forelse ($employeeDocs as $document)
                    @include('documents._row', ['document' => $document, 'owner' => true])
                @empty
                    <x-empty icon="clip" title="No employee documents" />
                @endforelse
            </div>
            <div class="px-5 py-3">{{ $employeeDocs->links() }}</div>
        </div>
    @endif

    <x-modal name="upload" title="Upload a document">
        <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="space-y-4" x-data="{ scope: '{{ auth()->user()->isAdmin() ? 'company' : 'mine' }}' }">
            @csrf
            <x-input label="Title" name="title" required />
            <x-select label="Category" name="category" :options="\App\Models\Document::CATEGORIES" />
            @if (auth()->user()->isAdmin())
                <div><label class="label">Who is it for?</label><select name="scope" x-model="scope" class="input"><option value="company">Everyone (company document)</option><option value="mine">Just me</option><option value="employee">A specific employee</option></select></div>
                <div x-show="scope === 'employee'"><x-select label="Employee" name="user_id" :options="$people" placeholder="Choose" /></div>
            @else
                <input type="hidden" name="scope" value="mine">
            @endif
            <x-input label="Expiry date (optional)" name="expires_on" type="date" hint="Visas, certificates and contracts: we'll flag them 30 days ahead." />
            <div><label class="label">File</label><input type="file" name="file" required class="block w-full text-sm text-brand-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-brand-800"><p class="mt-1 text-xs text-brand-500">PDF, Word, Excel, images or text · up to 10 MB</p></div>
            <div class="flex justify-end"><button class="btn-primary">Upload</button></div>
        </form>
    </x-modal>
</x-layouts.app>
