<div class="flex flex-col gap-16 lg:gap-20">
    @if ($spotlight)
        @php
            $spotLabel = $spotlight['popular']
                ? __('Often played on :app lately', ['app' => config('app.name')])
                : __('Picked from :chart', ['chart' => $featured?->name ?? __('the Deezer chart')]);
        @endphp
        <x-spotlight :spot="$spotlight" :label="$spotLabel" />
    @else
        <section class="max-w-2xl">
            <h1 class="display-mega">musix</h1>
            <p class="mt-4 text-lg text-muted">{{ __('The music catalogue cannot be reached right now. Reload this page in a moment.') }}</p>
        </section>
    @endif

    @if ($reco && count($reco['forYou']))
        {{-- Personal shelves: built from what this listener plays, saves, searches and opens --}}
        <section aria-labelledby="for-you-title">
            <div class="mb-5">
                <h2 id="for-you-title" class="section-title">{{ __('Made for you') }}</h2>
                @if ($reco['because'])
                    <p class="mt-2 text-muted">{{ __('Because you listen to :artists', ['artists' => \Illuminate\Support\Arr::join($reco['because'], ', ', ' & ')]) }}</p>
                @endif
            </div>
            <x-track-list :tracks="array_slice($reco['forYou'], 0, 20)" :compact="true" class="lg:grid lg:grid-flow-col lg:grid-cols-2 lg:grid-rows-[repeat(10,auto)] lg:gap-x-8" />
        </section>
    @endif

    @if ($reco && count($reco['onRepeat']) >= 3)
        <section aria-labelledby="on-repeat-title">
            <div class="mb-5">
                <h2 id="on-repeat-title" class="section-title">{{ __('On repeat') }}</h2>
                <p class="mt-2 text-muted">{{ __('The songs you play the most lately.') }}</p>
            </div>
            <x-track-list :tracks="$reco['onRepeat']" :compact="true" />
        </section>
    @endif

    @if ($reco)
        <x-artist-row :artists="$reco['artists']" :title="__('Artists you may like')" id="similar-artists" />
        <x-shelf :lists="$reco['albums']" :title="__('Albums you keep coming back to')" id="your-albums" />
    @endif

    {{-- Popular here: built from what every listener on this site plays --}}
    @if (count($popular['tracks']))
        <section aria-labelledby="trending-title">
            <div class="mb-5">
                <h2 id="trending-title" class="section-title">{{ __('Trending songs') }}</h2>
                <p class="mt-2 text-muted">{{ __('What listeners on :app are playing right now.', ['app' => config('app.name')]) }}</p>
            </div>
            <x-track-list :tracks="$popular['tracks']" :compact="true" @class(['lg:grid lg:grid-flow-col lg:grid-cols-2 lg:grid-rows-[repeat(10,auto)] lg:gap-x-8' => count($popular['tracks']) > 10]) />
        </section>
    @endif
    <x-artist-row :artists="$popular['artists']" :title="__('Popular artists')" :note="__('Most played by listeners on :app.', ['app' => config('app.name')])" id="popular-artists" />
    <x-shelf :lists="$popular['albums']" :title="__('Popular albums and singles')" :note="__('Most played by listeners on :app.', ['app' => config('app.name')])" id="popular-albums" />

    @foreach ([['featured', $featured?->name, $featuredTracks], ['chart', __('Deezer chart'), $chart]] as [$id, $title, $tracks])
        @if ($title && count($tracks))
            <section aria-labelledby="{{ $id }}-title">
                <h2 id="{{ $id }}-title" class="section-title mb-5">{{ $title }}</h2>
                <x-track-list :tracks="array_slice($tracks, 0, 20)" :compact="true" class="lg:grid lg:grid-flow-col lg:grid-cols-2 lg:grid-rows-[repeat(10,auto)] lg:gap-x-8" />
            </section>
        @endif
    @endforeach

    <x-artist-row :artists="$artists" :title="__('Trending artists')" id="artists" />

    <section aria-labelledby="genres-title">
        <h2 id="genres-title" class="section-title mb-2">{{ __('Genre shelf') }}</h2>
        <p class="mb-4 text-muted">{{ __('Pick a shelf to hear the most popular songs in that genre.') }}</p>
        <x-genre-crates :genres="$genres" />
    </section>

    <x-shelf :lists="$albums" :title="__('Rising albums')" id="albums" />
    <x-shelf :lists="$playlists" :title="__('Featured playlists')" id="playlists" />
</div>
