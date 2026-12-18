@props(['tracks', 'numbered' => true, 'compact' => false, 'removeAction' => null]) {{-- removeAction: Livewire method taking a track id --}}
@php
    $player = array_map(fn ($t) => $t->toPlayer(), $tracks);
    $listKey = 'tl-'.md5(implode(',', array_column($player, 'id')));
@endphp
@if (count($tracks))
    {{-- wire:key changes with the result set so Alpine re-reads the track data --}}
    <ol wire:key="{{ $listKey }}" x-data="{ tracks: @js($player) }" {{ $attributes->merge(['class' => 'flex flex-col']) }}>
        @foreach ($tracks as $i => $track)
            @php $key = $track->id; @endphp
            <li @class(['track-row group', 'track-row--compact' => $compact]) wire:key="{{ $listKey }}-{{ $i }}">
                <button type="button" class="grid size-9 place-items-center rounded-full text-sm tabular-nums text-muted hover:bg-felt-3 hover:text-paper"
                        @click="$store.player.playList(tracks, {{ $i }})"
                        :aria-label="$store.player.isCurrent(@js($key)) && $store.player.playing ? @js(__('Pause :title', ['title' => $track->title])) : @js(__('Play :title', ['title' => $track->title]))">
                    <span x-show="!$store.player.isCurrent(@js($key))" class="contents">
                        @if ($numbered)
                            <span class="group-hover:hidden group-focus-within:hidden">{{ $i + 1 }}</span>
                            <span class="hidden group-hover:inline group-focus-within:inline"><x-icon name="play" size="14" /></span>
                        @else
                            <x-icon name="play" size="14" />
                        @endif
                    </span>
                    <span x-cloak x-show="$store.player.isCurrent(@js($key))" class="eq" :class="!$store.player.playing && 'is-paused'"><i></i><i></i><i></i></span>
                </button>
                <div class="size-12 overflow-hidden rounded-[3px] bg-felt-3">
                    @if ($track->artwork)
                        <img src="{{ $track->artwork }}" alt="" width="48" height="48" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="size-full object-cover">
                    @endif
                </div>
                <div class="min-w-0">
                    <a href="{{ $track->url() }}" wire:navigate class="block truncate font-semibold hover:underline" :class="$store.player.isCurrent(@js($key)) && 'text-accent'">
                        @if ($track->explicit)<abbr title="{{ __('Explicit lyrics') }}" class="mr-1 inline-grid size-4 place-items-center rounded-sm bg-muted/30 align-[2px] text-[10px] font-bold no-underline">E</abbr>@endif{{ $track->title }}
                    </a>
                    @if ($track->artistUrl())
                        <a href="{{ $track->artistUrl() }}" wire:navigate class="block truncate text-sm text-muted hover:text-paper">{{ $track->artistName }}</a>
                    @else
                        <span class="block truncate text-sm text-muted">{{ $track->artistName }}</span>
                    @endif
                </div>
                @unless ($compact)
                    @if ($track->albumUrl())
                        <a href="{{ $track->albumUrl() }}" wire:navigate class="hidden truncate text-sm text-muted hover:text-paper md:block">{{ $track->albumTitle }}</a>
                    @else
                        <span class="hidden md:block"></span>
                    @endif
                @endunless
                <span class="hidden text-right text-sm tabular-nums text-muted md:block">{{ gmdate($track->duration >= 3600 ? 'G:i:s' : 'i:s', $track->duration) }}</span>
                <div class="flex items-center">
                    <button type="button" class="icon-btn" @click="$store.player.toggleSave(tracks[{{ $i }}])"
                            :aria-pressed="$store.player.isSaved(@js($key)).toString()" aria-label="{{ __('Save :title to library', ['title' => $track->title]) }}">
                        <span x-show="!$store.player.isSaved(@js($key))"><x-icon name="heart" size="18" /></span>
                        <span x-cloak x-show="$store.player.isSaved(@js($key))" class="text-accent"><x-icon name="heart-fill" size="18" /></span>
                    </button>
                    <button type="button" class="icon-btn" @click="$store.player.openPicker(tracks[{{ $i }}])" aria-label="{{ __('Add :title to a playlist', ['title' => $track->title]) }}" title="{{ __('Add to playlist') }}">
                        <x-icon name="playlist-add" size="18" />
                    </button>
                    <button type="button" class="icon-btn hidden sm:inline-grid" @click="$store.player.playNext(tracks[{{ $i }}])" aria-label="{{ __('Play :title next', ['title' => $track->title]) }}" title="{{ __('Play next') }}">
                        <x-icon name="plus" size="18" />
                    </button>
                    @if ($removeAction)
                        <button type="button" class="icon-btn hover:!text-[#f2a38a]" wire:click="{{ $removeAction }}(@js($track->id))" wire:loading.attr="disabled"
                                aria-label="{{ __('Remove :title from this playlist', ['title' => $track->title]) }}" title="{{ __('Remove from playlist') }}">
                            <x-icon name="trash" size="18" />
                        </button>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@else
    {{ $empty ?? '' }}
@endif
