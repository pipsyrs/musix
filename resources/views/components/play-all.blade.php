@props(['tracks', 'label' => null])
{{-- Controls for a whole list (favorites, playlists, albums): play/pause, shuffle, repeat, add to queue.
     Shuffle and repeat are the player's own settings, so they stay in step with the player bar. --}}
@if (count($tracks))
    @php $player = array_map(fn ($t) => $t->toPlayer(), $tracks); @endphp
    <div x-data="{ tracks: @js($player), ids: new Set(@js(array_column($player, 'id'))) }"
         {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }} role="group" aria-label="{{ __('List controls') }}">
        {{-- Playing from this list: the button pauses and resumes instead of starting over --}}
        <button type="button" class="btn btn-accent h-12 px-6"
                @click="ids.has($store.player.current?.id) ? $store.player.toggle() : $store.player.playAll(tracks)">
            <span x-show="!(ids.has($store.player.current?.id) && $store.player.playing)" class="contents"><x-icon name="play" size="18" /> {{ $label ?? __('Play all') }}</span>
            <span x-cloak x-show="ids.has($store.player.current?.id) && $store.player.playing" class="contents"><x-icon name="pause" size="18" /> {{ __('Pause') }}</span>
        </button>

        <button type="button" class="icon-btn size-12 ring-1 ring-inset ring-line" @click="$store.player.toggleShuffle()"
                :aria-pressed="$store.player.shuffle.toString()" :title="$store.player.shuffle ? @js(__('Shuffle: on')) : @js(__('Shuffle: off'))" aria-label="{{ __('Shuffle') }}">
            <x-icon name="shuffle" />
        </button>

        <button type="button" class="icon-btn size-12 ring-1 ring-inset ring-line" @click="$store.player.cycleRepeat()"
                :aria-pressed="($store.player.repeat !== 'off').toString()"
                :aria-label="@js(['off' => __('Repeat: off'), 'all' => __('Repeat: all'), 'one' => __('Repeat: one song')])[$store.player.repeat]"
                :title="@js(['off' => __('Repeat: off'), 'all' => __('Repeat: all'), 'one' => __('Repeat: one song')])[$store.player.repeat]">
            <span x-show="$store.player.repeat !== 'one'"><x-icon name="repeat" /></span>
            <span x-cloak x-show="$store.player.repeat === 'one'"><x-icon name="repeat-one" /></span>
        </button>

        <button type="button" class="icon-btn size-12 ring-1 ring-inset ring-line" @click="$store.player.enqueue(tracks)"
                aria-label="{{ __('Add all to the queue') }}" title="{{ __('Add all to the queue') }}">
            <x-icon name="queue" />
        </button>
    </div>
@endif
