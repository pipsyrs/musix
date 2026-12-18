@php $t = $track->toPlayer(); @endphp
<div class="flex flex-col gap-14" x-data="{ t: @js($t) }">
    <section class="grid gap-8 md:grid-cols-[minmax(0,22rem)_minmax(0,1fr)] md:items-end md:gap-12">
        <div class="relative mr-[18%] max-w-[22rem] md:mr-0">
            <div class="vinyl spin absolute inset-[3%] translate-x-[30%]" :class="$store.player.isCurrent(t.id) && $store.player.playing && 'is-playing'" aria-hidden="true">
                <div class="vinyl-label">@if ($track->artwork)<img src="{{ $track->artwork }}" alt="" referrerpolicy="no-referrer">@endif</div>
            </div>
            <div class="sleeve-art relative aspect-square overflow-hidden rounded-[3px] bg-felt-2 shadow-[0_2rem_4rem_rgb(0_0_0/0.5)]">
                @if ($track->artworkLarge)
                    <img src="{{ $track->artworkLarge }}" alt="{{ __('Cover of :name', ['name' => $track->title]) }}" width="352" height="352" fetchpriority="high" referrerpolicy="no-referrer" class="size-full object-cover">
                @endif
            </div>
        </div>

        <div class="relative z-10 min-w-0">
            <h1 class="display-mega break-words">{{ $track->title }}</h1>
            <p class="mt-4 text-lg">
                @if ($track->artistUrl())
                    <a href="{{ $track->artistUrl() }}" wire:navigate class="font-semibold hover:underline">{{ $track->artistName }}</a>
                @else
                    <span class="font-semibold">{{ $track->artistName }}</span>
                @endif
            </p>
            <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm text-muted">
                <div><dt class="sr-only">{{ __('Duration') }}</dt><dd>{{ gmdate($track->duration >= 3600 ? 'G:i:s' : 'i:s', $track->duration) }}</dd></div>
                @if ($track->albumUrl())<div><dt class="sr-only">{{ __('Album') }}</dt><dd><a href="{{ $track->albumUrl() }}" wire:navigate class="hover:text-paper hover:underline">{{ $track->albumTitle }}</a></dd></div>@endif
                @if ($track->explicit)<div><dt class="sr-only">{{ __('Content') }}</dt><dd>{{ __('Explicit lyrics') }}</dd></div>@endif
            </dl>
            <div class="mt-6 flex flex-wrap gap-3">
                <button type="button" class="btn btn-accent h-12 px-6" @click="$store.player.isCurrent(t.id) ? $store.player.toggle() : $store.player.playTrack(t)">
                    <span x-show="!($store.player.isCurrent(t.id) && $store.player.playing)" class="contents"><x-icon name="play" size="18" /> {{ __('Play') }}</span>
                    <span x-cloak x-show="$store.player.isCurrent(t.id) && $store.player.playing" class="contents"><x-icon name="pause" size="18" /> {{ __('Pause') }}</span>
                </button>
                <button type="button" class="btn btn-ghost h-12" @click="$store.player.toggleSave(t)" :aria-pressed="$store.player.isSaved(t.id).toString()">
                    <span x-show="!$store.player.isSaved(t.id)" class="contents"><x-icon name="heart" size="18" /> {{ __('Save') }}</span>
                    <span x-cloak x-show="$store.player.isSaved(t.id)" class="contents"><x-icon name="heart-fill" size="18" /> {{ __('Saved') }}</span>
                </button>
                <button type="button" class="btn btn-ghost h-12" @click="$store.player.openPicker(t)"><x-icon name="playlist-add" size="18" /> {{ __('Add to playlist') }}</button>
                <button type="button" class="btn btn-ghost h-12" @click="$store.player.playNext(t)"><x-icon name="plus" size="18" /> {{ __('Play next') }}</button>
            </div>
        </div>
    </section>

    <div class="grid gap-14 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] xl:items-start">
        <section aria-labelledby="lyrics-title" x-data="trackLyrics(t)" wire:ignore>
            <h2 id="lyrics-title" class="section-title mb-5">{{ __('Lyrics') }}</h2>
            <p x-show="loading" class="text-muted">{{ __('Looking for lyrics…') }}</p>
            <template x-if="!loading && lines?.length">
                <div class="max-h-[28rem] space-y-2 overflow-y-auto pr-2 text-xl font-semibold leading-snug">
                    <template x-for="(line, i) in lines" :key="i">
                        <p class="lyric-line" :class="(active === -1 || i === active) && 'is-active'" x-text="line[1] || '♪'"></p>
                    </template>
                </div>
            </template>
            <template x-if="!loading && !lines?.length && plain">
                <p class="max-h-[28rem] overflow-y-auto whitespace-pre-line pr-2 text-lg leading-relaxed text-paper/85" x-text="plain"></p>
            </template>
            <p x-show="!loading && !lines?.length && !plain" class="max-w-prose text-muted">{{ __('Lyrics for this song are not available on LRCLIB yet.') }}</p>
        </section>

    </div>

    @if (count($more))
        <section aria-labelledby="more-title">
            <h2 id="more-title" class="section-title mb-4">{{ __('More from :artist', ['artist' => $track->artistName]) }}</h2>
            <x-track-list :tracks="$more" :numbered="false" />
        </section>
    @endif
</div>
