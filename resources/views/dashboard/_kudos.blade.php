@if ($kudos->isNotEmpty())
    <div class="card card-body">
        <h3 class="card-title mb-3">Kudos for you</h3>
        @foreach ($kudos as $kudo)
            <div class="flex gap-3 py-2">
                <x-avatar :user="$kudo->sender" size="sm" />
                <div class="text-sm">
                    <p class="text-brand-800"><span class="font-semibold">{{ $kudo->sender->name }}</span> · <span class="text-rust-600">{{ \App\Models\Kudo::BADGES[$kudo->badge] ?? 'Kudos' }}</span></p>
                    <p class="text-xs text-brand-600">{{ $kudo->message }}</p>
                </div>
            </div>
        @endforeach
    </div>
@endif
