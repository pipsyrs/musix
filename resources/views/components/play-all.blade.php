@props(['tracks', 'label' => null])
@if (count($tracks))
    <button type="button" x-data="{ tracks: @js(array_map(fn ($t) => $t->toPlayer(), $tracks)) }"
            @click="$store.player.playList(tracks, 0)" {{ $attributes->merge(['class' => 'btn btn-accent']) }}>
        <x-icon name="play" size="18" /> {{ $label ?? __('Play all') }}
    </button>
@endif
