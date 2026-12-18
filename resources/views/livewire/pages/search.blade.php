<div class="flex flex-col gap-10">
    <section>
        <h1 class="display-mega">{{ __('Search') }}</h1>
        <form class="mt-6 max-w-3xl" role="search" wire:submit="$refresh">
            <label for="q" class="sr-only">{{ __('Song title, artist or album') }}</label>
            <div class="relative">
                <x-icon name="search" class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-muted" />
                <input id="q" type="search" wire:model.live.debounce.450ms="q" maxlength="{{ config('music.search.max_length') }}"
                       autocomplete="off" autofocus placeholder="{{ __('Song title, artist or album') }}" class="field h-14 pl-12 text-lg">
            </div>
        </form>
        <p wire:loading.delay class="mt-3 text-sm text-muted">{{ __('Searching…') }}</p>
    </section>

    @if ($throttled)
        <p class="rounded-xl bg-felt-2 p-4 text-paper">{{ __('Too many searches in a minute. Wait a moment, then type again.') }}</p>
    @elseif ($results === null)
        <section aria-labelledby="browse-title">
            <h2 id="browse-title" class="section-title mb-4">{{ __('Or browse a shelf') }}</h2>
            <x-genre-crates :genres="$genres" />
        </section>
    @elseif (! count($results['tracks']) && ! count($results['artists']) && ! count($results['albums']))
        <p class="max-w-prose text-lg text-muted">{{ __('No results for ":query". Try another spelling, or search just the artist name.', ['query' => $query]) }}</p>
    @else
        <div wire:key="results-{{ md5($query) }}" class="flex flex-col gap-12">
            <x-artist-row :artists="$results['artists']" :title="__('Artists')" id="artists" />
            @if (count($results['tracks']))
                <section aria-labelledby="tracks-title">
                    <div class="mb-4 flex items-end justify-between gap-4">
                        <h2 id="tracks-title" class="section-title">{{ __('Songs') }}</h2>
                        <x-play-all :tracks="$results['tracks']" class="hidden sm:inline-flex" />
                    </div>
                    <x-track-list :tracks="$results['tracks']" :numbered="false" />
                </section>
            @endif
            <x-shelf :lists="$results['albums']" :title="__('Albums')" id="albums" />
        </div>
    @endif
</div>
