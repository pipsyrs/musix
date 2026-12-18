@props(['spot', 'label', 'heading' => 'h1'])
{{-- One song in the spotlight, its record half out of the sleeve. Picked by App\Music\Trending::spotlight. --}}
@php
    $heading = $heading === 'h2' ? 'h2' : 'h1';
    $hero = $spot['track'];
    $queue = array_map(fn ($t) => $t->toPlayer(), $spot['queue']);
@endphp
<section class="grid items-center gap-8 md:grid-cols-[minmax(0,26rem)_minmax(0,1fr)] md:gap-12" x-data="{ t: @js($hero->toPlayer()), queue: @js($queue) }" aria-labelledby="spotlight-title" wire:key="spotlight-{{ $hero->id }}">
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
        <p class="text-muted">{{ $label }}</p>
        <{{ $heading }} id="spotlight-title" @class(['mt-3 break-words', 'display-mega' => $heading === 'h1', 'font-display text-[clamp(2.75rem,7vw,6rem)] font-black leading-[0.88]' => $heading !== 'h1'])>
            <a href="{{ $hero->url() }}" wire:navigate class="hover:underline decoration-4 underline-offset-8">{{ $hero->title }}</a>
        </{{ $heading }}>
        <div class="mt-6 flex flex-wrap items-center gap-3">
            <button type="button" class="btn btn-accent h-12 px-6" @click="$store.player.isCurrent(t.id) ? $store.player.toggle() : $store.player.playList(queue, 0)">
                <span x-show="!($store.player.isCurrent(t.id) && $store.player.playing)" class="contents"><x-icon name="play" size="18" /> {{ __('Play') }}</span>
                <span x-cloak x-show="$store.player.isCurrent(t.id) && $store.player.playing" class="contents"><x-icon name="pause" size="18" /> {{ __('Pause') }}</span>
            </button>
            <button type="button" class="btn btn-ghost h-12" @click="$store.player.toggleSave(t)" :aria-pressed="$store.player.isSaved(t.id).toString()">
                <span x-show="!$store.player.isSaved(t.id)" class="contents"><x-icon name="heart" size="18" /> {{ __('Save') }}</span>
                <span x-cloak x-show="$store.player.isSaved(t.id)" class="contents"><x-icon name="heart-fill" size="18" /> {{ __('Saved') }}</span>
            </button>
            @if ($hero->artistUrl())
                <a href="{{ $hero->artistUrl() }}" wire:navigate class="ml-1 text-lg text-muted hover:text-paper">{{ $hero->artistName }}</a>
            @else
                <span class="ml-1 text-lg text-muted">{{ $hero->artistName }}</span>
            @endif
        </div>
    </div>
</section>
