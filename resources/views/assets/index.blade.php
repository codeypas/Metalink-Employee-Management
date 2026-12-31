<x-layouts.app title="Assets">
    @php $blank = ['id' => null, 'name' => '', 'asset_tag' => '', 'category' => 'laptop', 'serial_number' => '', 'assigned_to' => '', 'condition' => 'good', 'purchased_on' => '', 'cost' => '', 'status' => '', 'notes' => '']; @endphp
    <div x-data="{ form: {{ Js::from($blank) }}, blank: {{ Js::from($blank) }}, edit(asset) { this.form = { ...this.blank, ...asset }; $dispatch('open-modal', 'asset') } }">
        <x-page-header title="Assets" subtitle="Laptops, phones, licences and equipment, and who has them.">
            @if (auth()->user()->isAdmin())
                <button class="btn-primary" x-on:click="edit({})"><x-icon name="plus" class="size-4" /> Add asset</button>
            @endif
        </x-page-header>

        <div class="card mb-6">
            <div class="border-b border-brand-100 px-5 py-4"><h3 class="card-title">Assigned to me</h3></div>
            <div class="grid gap-3 p-5 sm:grid-cols-2 xl:grid-cols-4">
                @forelse ($mine as $asset)
                    <div class="flex items-center gap-3 rounded-xl border border-brand-100 p-3">
                        <span class="inline-flex size-10 items-center justify-center rounded-xl bg-aqua-50 text-aqua-600"><x-icon name="computer" class="size-5" /></span>
                        <div class="min-w-0"><p class="truncate text-sm font-semibold text-brand-900">{{ $asset->name }}</p><p class="text-xs text-brand-500">{{ $asset->asset_tag }} · since {{ $asset->assigned_on?->format('M j, Y') ?? '—' }}</p></div>
                    </div>
                @empty
                    <p class="text-sm text-brand-500 sm:col-span-2 xl:col-span-4">No equipment assigned to you.</p>
                @endforelse
            </div>
        </div>

        @if ($assets)
            <div class="mb-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <x-stat label="Available" :value="$summary['available'] ?? 0" icon="inbox" tone="green" />
                <x-stat label="Assigned" :value="$summary['assigned'] ?? 0" icon="user" tone="aqua" />
                <x-stat label="In repair" :value="$summary['repair'] ?? 0" icon="cog" tone="amber" />
                <x-stat label="Retired" :value="$summary['retired'] ?? 0" icon="trash" />
            </div>
            <div class="card">
                <form method="GET" class="grid gap-3 border-b border-brand-100 p-4 sm:grid-cols-4">
                    <input type="search" name="q" value="{{ request('q') }}" class="input sm:col-span-2" placeholder="Search name, tag or serial">
                    <x-select name="category" :options="\App\Models\Asset::CATEGORIES" :selected="request('category')" placeholder="All categories" onchange="this.form.submit()" />
                    <x-select name="status" :options="['available' => 'Available', 'assigned' => 'Assigned', 'repair' => 'In repair', 'retired' => 'Retired']" :selected="request('status')" placeholder="Any status" onchange="this.form.submit()" />
                </form>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Tag</th><th>Asset</th><th>Category</th><th>Holder</th><th>Condition</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($assets as $asset)
                                <tr>
                                    <td class="font-mono text-xs">{{ $asset->asset_tag }}</td>
                                    <td><p class="font-medium text-brand-900">{{ $asset->name }}</p>@if ($asset->serial_number)<p class="text-xs text-brand-400">S/N {{ $asset->serial_number }}</p>@endif</td>
                                    <td>{{ \App\Models\Asset::CATEGORIES[$asset->category] ?? $asset->category }}</td>
                                    <td>@if ($asset->holder)<span class="flex items-center gap-2"><x-avatar :user="$asset->holder" size="xs" />{{ $asset->holder->name }}</span>@else<span class="text-brand-400">—</span>@endif</td>
                                    <td>{{ ucfirst($asset->condition) }}</td>
                                    <td><x-status :value="$asset->status" /></td>
                                    <td class="text-right"><button class="btn-ghost btn-sm" x-on:click="edit({{ Js::from([...$asset->only(['id', 'name', 'asset_tag', 'category', 'serial_number', 'condition', 'status', 'notes', 'cost']), 'assigned_to' => (string) ($asset->assigned_to ?? ''), 'purchased_on' => $asset->purchased_on?->toDateString() ?? '']) }})">Edit</button></td>
                                </tr>
                            @empty
                                <tr><td colspan="7"><x-empty icon="computer" title="No assets found" /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3">{{ $assets->links() }}</div>
            </div>

            <x-modal name="asset" title="Asset" width="max-w-2xl">
                @include('assets._form')
                <template x-if="form.id">
                    <form method="POST" :action="'{{ url('assets') }}/' + form.id" class="mt-4 border-t border-brand-100 pt-4" onsubmit="return confirm('Delete this asset?')">@csrf @method('DELETE')<button class="btn-danger btn-sm"><x-icon name="trash" class="size-4" /> Delete asset</button></form>
                </template>
            </x-modal>
        @endif
    </div>
</x-layouts.app>
