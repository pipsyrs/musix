<div class="flex flex-col gap-16 lg:gap-20">
    @if ($hero)
        {{-- Hero: the #1 song right now, its record half out of the sleeve --}}
        <section class="grid items-center gap-8 md:grid-cols-[minmax(0,26rem)_minmax(0,1fr)] md:gap-12" x-data="{ t: @js($hero->toPlayer()) }" aria-labelledby="hero-title">
            <div class="relative mr-[22%] max-w-[26rem] md:mr-0">
                <div class="vinyl spin absolute inset-[3%] translate-x-[38%]" :class="$store.player.isCurrent(t.id) && $store.player.playing && 'is-playing'" aria-hidden="true">
                    <div class="vinyl-label">@if ($hero->artwork)<img src="{{ $hero->artwork }}" alt="" referrerpolicy="no-referrer">@endif</div>
                </div>
                <div class="sleeve-art relative aspect-square overflow-hidden rounded-[3px] bg-felt-2 shadow-[0_2rem_4rem_rgb(0_0_0/0.5)]">
                    @if ($hero->artworkLarge)
                        <img src="{{ $hero->artworkLarge }}" alt="{{ __('Cover of :name', ['name' => $hero->albumTitle ?? $hero->title]) }}" width="416" height="416" fetchpriority="high" referrerpolicy="no-referrer" class="size-full object-cover">
                    @endif
                </div>
            </div>

            <div class="hero-enter relative z-10 min-w-0">
                <p class="text-muted">{{ __('Number one on :chart right now', ['chart' => $featured?->name ?? __('the Deezer chart')]) }}</p>
                <h1 id="hero-title" class="display-mega mt-3 break-words">{{ $hero->title }}</h1>
                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <button type="button" class="btn btn-accent h-12 px-6" @click="$store.player.playList(@js(array_map(fn ($t) => $t->toPlayer(), $featuredTracks ?: $chart)), 0)">
                        <span x-show="!($store.player.isCurrent(t.id) && $store.player.playing)" class="contents"><x-icon name="play" size="18" /> {{ __('Play') }}</span>
                        <span x-cloak x-show="$store.player.isCurrent(t.id) && $store.player.playing" class="contents"><x-icon name="pause" size="18" /> {{ __('Pause') }}</span>
                    </button>
                    <button type="button" class="btn btn-ghost h-12" @click="$store.player.toggleSave(t)" :aria-pressed="$store.player.isSaved(t.id).toString()">
                        <span x-show="!$store.player.isSaved(t.id)" class="contents"><x-icon name="heart" size="18" /> {{ __('Save') }}</span>
                        <span x-cloak x-show="$store.player.isSaved(t.id)" class="contents"><x-icon name="heart-fill" size="18" /> {{ __('Saved') }}</span>
                    </button>
                    @if ($hero->artistUrl())
                        <a href="{{ $hero->artistUrl() }}" wire:navigate class="ml-1 text-lg text-muted hover:text-paper">{{ $hero->artistName }}</a>
                    @endif
                </div>
            </div>
        </section>
    @else
        <section class="max-w-2xl">
            <h1 class="display-mega">musix</h1>
            <p class="mt-4 text-lg text-muted">{{ __('The music catalogue cannot be reached right now. Reload this page in a moment.') }}</p>
        </section>
    @endif

    @if ($reco && count($reco['forYou']))
        {{-- Personal shelves: built from what this listener plays, saves, searches and opens --}}
        <section aria-labelledby="for-you-title">
            <div class="mb-5 flex items-end justify-between gap-4">
                <div class="min-w-0">
                    <h2 id="for-you-title" class="section-title">{{ __('Made for you') }}</h2>
                    @if ($reco['because'])
                        <p class="mt-2 text-muted">{{ __('Because you listen to :artists', ['artists' => \Illuminate\Support\Arr::join($reco['because'], ', ', ' & ')]) }}</p>
                    @endif
                </div>
                <x-play-all :tracks="$reco['forYou']" class="hidden sm:inline-flex" />
            </div>
            <x-track-list :tracks="array_slice($reco['forYou'], 0, 20)" :compact="true" class="lg:grid lg:grid-flow-col lg:grid-cols-2 lg:grid-rows-[repeat(10,auto)] lg:gap-x-8" />
        </section>
    @endif

    @if ($reco && count($reco['onRepeat']) >= 3)
        <section aria-labelledby="on-repeat-title">
            <div class="mb-5 flex items-end justify-between gap-4">
                <div class="min-w-0">
                    <h2 id="on-repeat-title" class="section-title">{{ __('On repeat') }}</h2>
                    <p class="mt-2 text-muted">{{ __('The songs you play the most lately.') }}</p>
                </div>
                <x-play-all :tracks="$reco['onRepeat']" class="hidden sm:inline-flex" />
            </div>
            <x-track-list :tracks="$reco['onRepeat']" :compact="true" />
        </section>
    @endif

    @if ($reco)
        <x-artist-row :artists="$reco['artists']" :title="__('Artists you may like')" id="similar-artists" />
        <x-shelf :lists="$reco['albums']" :title="__('Albums you keep coming back to')" id="your-albums" />
    @endif

    @foreach ([['featured', $featured?->name, $featuredTracks], ['chart', __('Deezer chart'), $chart]] as [$id, $title, $tracks])
        @if ($title && count($tracks))
            <section aria-labelledby="{{ $id }}-title">
                <div class="mb-5 flex items-end justify-between gap-4">
                    <h2 id="{{ $id }}-title" class="section-title">{{ $title }}</h2>
                    <x-play-all :tracks="$tracks" class="hidden sm:inline-flex" />
                </div>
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
