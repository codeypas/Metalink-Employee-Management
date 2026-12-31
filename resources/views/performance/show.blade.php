<x-layouts.app :title="'Performance · '.$person->name">
    <x-page-header :title="$person->name" :subtitle="'Performance · '.($person->job_title ?? '').($person->department ? ', '.$person->department->name : '')">
        <a href="{{ route('people.show', $person) }}" class="btn-ghost"><x-icon name="user" class="size-4" /> Profile</a>
        @if ($canReview)<button class="btn-primary" x-data x-on:click="$dispatch('open-modal', 'review')"><x-icon name="pencil" class="size-4" /> Write review</button>@endif
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        @include('performance._score-card', ['score' => $score, 'title' => $person->is(auth()->user()) ? 'My performance' : 'Performance'])
        <div class="card card-body xl:col-span-2">
            <h3 class="card-title mb-3">Score trend, last 6 months</h3>
            <div class="h-56" x-data="chart({{ Js::from([
                'type' => 'line',
                'data' => ['labels' => $history->pluck('label'), 'datasets' => [['label' => 'Score', 'data' => $history->pluck('total'), 'borderColor' => '#C2412C', 'backgroundColor' => 'rgba(194,65,44,0.12)', 'fill' => true, 'tension' => 0.35, 'pointRadius' => 4]]],
                'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['min' => 0, 'max' => 100]]],
            ]) }})"><canvas x-ref="canvas"></canvas></div>
        </div>
    </div>

    <div class="card card-body mt-6">
        <h3 class="card-title mb-4">Reviews</h3>
        <div class="grid gap-4 lg:grid-cols-2">
            @forelse ($reviews as $review)
                @include('performance._review-card')
            @empty
                <p class="text-sm text-brand-500">No reviews yet.</p>
            @endforelse
        </div>
    </div>

    @if ($canReview)
        <x-modal name="review" title="Review for {{ $person->name }}" width="max-w-2xl">
            <form method="POST" action="{{ route('reviews.store', $person) }}" class="space-y-4">
                @csrf
                <x-input label="Period" name="period" :value="'Q'.now()->quarter.' '.now()->year" required />
                <div class="grid gap-3 sm:grid-cols-4">
                    @foreach (['quality' => 'Quality', 'productivity' => 'Productivity', 'teamwork' => 'Teamwork', 'initiative' => 'Initiative'] as $field => $label)
                        <x-select :label="$label" :name="$field" :options="[5 => '5 · Outstanding', 4 => '4 · Strong', 3 => '3 · Meets', 2 => '2 · Below', 1 => '1 · Poor']" selected="3" />
                    @endforeach
                </div>
                <x-textarea label="Strengths" name="strengths" rows="2" />
                <x-textarea label="Areas to improve" name="improvements" rows="2" />
                <x-textarea label="Goals for next period" name="goals" rows="2" />
                <div class="flex justify-end"><button class="btn-primary">Submit review</button></div>
            </form>
        </x-modal>
    @endif
</x-layouts.app>
