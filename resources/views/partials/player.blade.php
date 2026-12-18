<div x-data class="contents">
    {{-- Toast --}}
    <div x-cloak x-show="$store.player.toastText" x-transition.opacity
         class="fixed inset-x-0 bottom-[calc(var(--player-h)+var(--remote-h)+1rem)] z-[60] mx-auto w-fit max-w-[90vw] rounded-full bg-paper px-5 py-2.5 text-sm font-semibold text-felt shadow-xl"
         role="status" aria-live="polite" x-text="$store.player.toastText"></div>

    {{-- Official video. YouTube requires a visible player (min 200x200): hiding it tucks the
         dock away but keeps it rendered, and it always shows on the now-playing screen. --}}
    <div id="video-dock" x-cloak x-show="$store.player.mode === 'video'" class="video-dock"
         :class="{ 'is-expanded': $store.player.expanded, 'is-tucked': $store.player.videoHidden && !$store.player.expanded }"
         :aria-hidden="($store.player.videoHidden && !$store.player.expanded).toString()">
        <div x-show="!$store.player.expanded" class="flex h-8 items-center justify-between gap-2 bg-felt-2 pl-3 pr-1 text-xs text-muted">
            <span class="truncate">{{ __('Official video from YouTube') }}</span>
            <span class="flex shrink-0 items-center">
                <button type="button" class="rounded px-2 py-1 font-semibold text-paper hover:underline" @click="$store.player.expand()">{{ __('Enlarge') }}</button>
                <button type="button" class="grid size-7 place-items-center rounded text-paper hover:bg-felt-3" @click="$store.player.setVideoHidden(true)" aria-label="{{ __('Hide video') }}" title="{{ __('Hide video') }}"><x-icon name="close" size="14" /></button>
            </span>
        </div>
        <div class="video-frame"><div id="yt-player"></div></div>
    </div>

    {{-- Bottom bar --}}
    <section x-cloak x-show="$store.player.current" aria-label="{{ __('Music player') }}"
             class="fixed inset-x-0 bottom-0 z-40 h-[var(--player-h)] border-t border-line bg-felt-2/95 backdrop-blur-md">
        <div class="absolute inset-x-0 top-0 h-0.5 bg-line md:hidden">
            <div class="h-full bg-accent" :style="`width:${$store.player.progress}%`"></div>
        </div>

        <div class="mx-auto grid h-full max-w-[1600px] grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-2 px-3 sm:gap-4 sm:px-6 md:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,1fr)]">
            <button type="button" class="flex min-w-0 items-center gap-3 text-left" @click="$store.player.expand()" aria-label="{{ __('Open now playing') }}">
                <div class="vinyl spin w-14 shrink-0" :class="$store.player.playing && 'is-playing'">
                    <div class="vinyl-label"><img :src="$store.player.current?.artwork" alt="" referrerpolicy="no-referrer" x-show="$store.player.current?.artwork"></div>
                </div>
                <div class="min-w-0">
                    <p class="truncate font-semibold" x-text="$store.player.current?.title"></p>
                    <p class="truncate text-sm text-muted">
                        <span x-text="$store.player.current?.artist"></span><span x-show="$store.player.mode === 'preview'" class="text-accent">, {{ __('preview') }}</span>
                    </p>
                </div>
            </button>

            <div class="flex flex-col items-center gap-0.5">
                <div class="flex items-center gap-1 sm:gap-2">
                    <button type="button" class="icon-btn hidden md:inline-grid" @click="$store.player.toggleShuffle()" :aria-pressed="$store.player.shuffle.toString()" aria-label="{{ __('Shuffle') }}"><x-icon name="shuffle" size="18" /></button>
                    <button type="button" class="icon-btn hidden sm:inline-grid" @click="$store.player.prev()" aria-label="{{ __('Previous song') }}"><x-icon name="prev" size="18" /></button>
                    <button type="button" class="grid size-11 place-items-center rounded-full bg-paper text-felt transition active:scale-95" @click="$store.player.toggle()" :aria-label="$store.player.playing ? @js(__('Pause')) : @js(__('Play'))" :aria-busy="$store.player.loading.toString()">
                        <span x-show="!$store.player.playing"><x-icon name="play" /></span>
                        <span x-show="$store.player.playing"><x-icon name="pause" /></span>
                    </button>
                    <button type="button" class="icon-btn" @click="$store.player.next()" aria-label="{{ __('Next song') }}"><x-icon name="next" size="18" /></button>
                    <button type="button" class="icon-btn hidden md:inline-grid" @click="$store.player.cycleRepeat()" :aria-pressed="($store.player.repeat !== 'off').toString()" :aria-label="@js(['off' => __('Repeat: off'), 'all' => __('Repeat: all'), 'one' => __('Repeat: one song')])[$store.player.repeat]">
                        <span x-show="$store.player.repeat !== 'one'"><x-icon name="repeat" size="18" /></span>
                        <span x-show="$store.player.repeat === 'one'"><x-icon name="repeat-one" size="18" /></span>
                    </button>
                </div>
                <div class="hidden w-full items-center gap-3 text-xs tabular-nums text-muted md:flex">
                    <span class="w-10 text-right" x-text="$fmt($store.player.time)"></span>
                    <div class="groove flex-1" role="slider" tabindex="0" aria-label="{{ __('Song position') }}" aria-valuemin="0" :aria-valuemax="Math.round($store.player.duration)" :aria-valuenow="Math.round($store.player.time)" :aria-valuetext="$fmt($store.player.time)"
                         @click="$store.player.seekFromEvent($event)" @keydown="$store.player.seekKey($event)">
                        <div class="groove-fill" :style="`width:${$store.player.progress}%`"></div>
                    </div>
                    <span class="w-10" x-text="$fmt($store.player.duration)"></span>
                </div>
            </div>

            <div class="flex items-center justify-end gap-1">
                <div class="hidden items-center gap-1 md:flex">
                <button type="button" class="icon-btn" @click="$store.player.toggleSave($store.player.current)" :aria-pressed="$store.player.isSaved($store.player.current?.id).toString()" aria-label="{{ __('Save to library') }}">
                    <span x-show="!$store.player.isSaved($store.player.current?.id)"><x-icon name="heart" /></span>
                    <span x-show="$store.player.isSaved($store.player.current?.id)" class="text-accent"><x-icon name="heart-fill" /></span>
                </button>
                <button type="button" class="icon-btn" @click="$store.player.openPicker($store.player.current)" aria-label="{{ __('Add to playlist') }}" title="{{ __('Add to playlist') }}"><x-icon name="playlist-add" /></button>
                <button type="button" class="icon-btn" x-show="$store.player.mode === 'video'" @click="$store.player.setVideoHidden(!$store.player.videoHidden)"
                        :aria-pressed="(!$store.player.videoHidden).toString()" :aria-label="$store.player.videoHidden ? @js(__('Show video')) : @js(__('Hide video'))" :title="$store.player.videoHidden ? @js(__('Show video')) : @js(__('Hide video'))">
                    <span x-show="$store.player.videoHidden"><x-icon name="video-off" /></span>
                    <span x-show="!$store.player.videoHidden"><x-icon name="video" /></span>
                </button>
                <button type="button" class="icon-btn" @click="$store.player.expand('lyrics')" aria-label="{{ __('Lyrics') }}"><x-icon name="lyrics" /></button>
                <button type="button" class="icon-btn" @click="$store.player.expand('queue')" aria-label="{{ __('Queue') }}"><x-icon name="queue" /></button>
                <button type="button" class="icon-btn hidden lg:inline-grid" @click="$store.player.toggleMute()" :aria-label="$store.player.muted ? @js(__('Unmute')) : @js(__('Mute'))">
                    <span x-show="!$store.player.muted"><x-icon name="volume" /></span>
                    <span x-show="$store.player.muted"><x-icon name="mute" /></span>
                </button>
                <input type="range" min="0" max="1" step="0.01" class="volume hidden w-24 lg:block" aria-label="{{ __('Volume') }}"
                       :value="$store.player.muted ? 0 : $store.player.volume" :style="`--fill:${($store.player.muted ? 0 : $store.player.volume) * 100}%`"
                       @input="$store.player.setVolume($event.target.value)">
                </div>
                <button type="button" class="icon-btn relative" x-show="$store.player.hasDevices()" @click="$store.player.openDevices()" aria-label="{{ __('Play on') }}" title="{{ __('Play on') }}" aria-haspopup="dialog">
                    <x-icon name="devices" />
                    <span x-show="$store.player.devices.length > 1" class="absolute right-1.5 top-1.5 size-2 rounded-full bg-accent" aria-hidden="true"></span>
                </button>
                <button type="button" class="icon-btn" @click="$store.player.close()" aria-label="{{ __('Close player') }}" title="{{ __('Close player') }}"><x-icon name="close" /></button>
            </div>
        </div>
    </section>

    {{-- Another device of this account plays the music --}}
    <div x-cloak x-show="$store.player.remoteDevice()" x-transition.opacity
         class="fixed inset-x-0 z-40 h-[var(--remote-h)] bg-accent text-on-accent"
         :class="$store.player.current ? 'bottom-[var(--player-h)]' : 'bottom-0'">
        <div class="mx-auto flex h-full max-w-[1600px] items-center gap-2 px-3 text-sm sm:px-6">
            <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left" @click="$store.player.openDevices()" aria-haspopup="dialog">
                <x-icon name="devices" size="18" />
                <span class="truncate">
                    <span class="font-semibold">{{ __('Playing on') }} <span x-text="$store.player.remoteDevice()?.name"></span></span><template x-if="$store.player.remoteDevice()?.track"><span class="opacity-80"> · <span x-text="$store.player.remoteDevice().track.title"></span> – <span x-text="$store.player.remoteDevice().track.artist"></span></span></template>
                </span>
            </button>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full hover:bg-black/10" @click="$store.player.remoteControl($store.player.remoteDevice()?.playing ? 'pause' : 'play')"
                    :aria-label="$store.player.remoteDevice()?.playing ? @js(__('Pause')) : @js(__('Play'))">
                <span x-show="!$store.player.remoteDevice()?.playing"><x-icon name="play" size="18" /></span>
                <span x-show="$store.player.remoteDevice()?.playing"><x-icon name="pause" size="18" /></span>
            </button>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full hover:bg-black/10" @click="$store.player.remoteControl('next')" aria-label="{{ __('Next song') }}"><x-icon name="next" size="16" /></button>
            <button type="button" class="shrink-0 rounded-full bg-black/15 px-3 py-1 font-semibold hover:bg-black/25 disabled:opacity-60" :disabled="$store.player.deviceBusy" @click="$store.player.pullFrom($store.player.remoteDevice()?.id, true)">{{ __('Play here') }}</button>
        </div>
    </div>

    {{-- Now playing --}}
    <div x-cloak x-show="$store.player.expanded" x-trap.noscroll="$store.player.expanded"
         x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="opacity-0 translate-y-6"
         x-transition:leave="transition duration-200 ease-in" x-transition:leave-end="opacity-0 translate-y-6"
         @keydown.escape.window="$store.player.collapse()" @scroll="$store.player.syncDock()"
         class="fixed inset-0 z-50 overflow-y-auto overflow-x-hidden bg-felt" role="dialog" aria-modal="true" aria-label="{{ __('Now playing') }}">
        <template x-if="$store.player.current">
            <div class="mx-auto grid min-h-full max-w-[1500px] gap-8 px-5 py-6 sm:px-10 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] lg:gap-16 lg:py-10">
                <div class="flex items-center justify-between lg:col-span-2">
                    <p class="text-sm text-muted" x-text="@js(__('Song :index of :total in the queue')).replace(':index', $store.player.index + 1).replace(':total', $store.player.queue.length)"></p>
                    <button type="button" class="btn btn-ghost h-10" @click="$store.player.collapse()"><x-icon name="chevron-down" size="18" /> {{ __('Close') }}</button>
                </div>

                <div class="relative mx-auto w-full self-center">
                    {{-- Official video: the record slides out from behind it like a sleeve --}}
                    <div x-show="$store.player.mode === 'video'" class="relative mr-[12%]">
                        <div class="vinyl spin absolute right-0 top-1/2 w-[56%] -translate-y-1/2 translate-x-[22%]" :class="$store.player.playing && 'is-playing'" aria-hidden="true">
                            <div class="vinyl-label"><img :src="$store.player.current.artwork" alt="" referrerpolicy="no-referrer"></div>
                        </div>
                        <div data-video-slot class="relative aspect-video w-full rounded-md bg-vinyl shadow-[0_2rem_4rem_rgb(0_0_0/0.5)]"></div>
                    </div>

                    {{-- Preview: turntable --}}
                    <div x-show="$store.player.mode !== 'video'" class="relative mx-auto aspect-square w-[78%] max-w-[34rem] sm:w-[85%] lg:w-full">
                        <div class="vinyl spin absolute inset-0" :class="$store.player.playing && 'is-playing'">
                            <div class="vinyl-label"><img :src="$store.player.current.artworkLarge" alt="" referrerpolicy="no-referrer" x-show="$store.player.current.artworkLarge"></div>
                        </div>
                        <svg class="tonearm pointer-events-none absolute -right-[6%] -top-[4%] w-[46%]" :class="$store.player.playing && 'is-down'" viewBox="0 0 200 260" aria-hidden="true">
                            <circle cx="164" cy="30" r="26" fill="#2a3b33" stroke="#0e1612" stroke-width="3"/>
                            <circle cx="164" cy="30" r="9" fill="var(--color-brass)"/>
                            <path d="M164 30 L150 190 L118 236" fill="none" stroke="#c9c2b0" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
                            <rect x="96" y="226" width="36" height="22" rx="4" transform="rotate(-34 114 237)" fill="#e9e2cf" stroke="#0e1612" stroke-width="2"/>
                        </svg>
                    </div>
                </div>

                <div class="flex min-w-0 flex-col gap-6 lg:max-h-[calc(100dvh-9rem)]">
                    <div>
                        <h2 class="display-mega break-words text-[clamp(2.75rem,6vw,6rem)]" x-text="$store.player.current.title"></h2>
                        <a :href="$store.player.current.artistUrl || '#'" wire:navigate @click="$store.player.collapse()" class="mt-3 inline-block text-lg text-muted hover:text-paper" x-text="$store.player.current.artist"></a>
                        <p x-show="$store.player.mode === 'preview'" class="mt-2 text-sm text-muted">{{ __('30-second preview from Deezer. The full version is not available.') }}</p>
                    </div>

                    <div>
                        <div class="groove" role="slider" tabindex="0" aria-label="{{ __('Song position') }}" aria-valuemin="0" :aria-valuemax="Math.round($store.player.duration)" :aria-valuenow="Math.round($store.player.time)" :aria-valuetext="$fmt($store.player.time)"
                             @click="$store.player.seekFromEvent($event)" @keydown="$store.player.seekKey($event)">
                            <div class="groove-fill" :style="`width:${$store.player.progress}%`"></div>
                        </div>
                        <div class="flex justify-between text-xs tabular-nums text-muted">
                            <span x-text="$fmt($store.player.time)"></span><span x-text="$fmt($store.player.duration)"></span>
                        </div>
                        <div class="mt-3 flex items-center gap-2">
                            <button type="button" class="icon-btn" @click="$store.player.toggleShuffle()" :aria-pressed="$store.player.shuffle.toString()" aria-label="{{ __('Shuffle') }}"><x-icon name="shuffle" /></button>
                            <button type="button" class="icon-btn" @click="$store.player.prev()" aria-label="{{ __('Previous song') }}"><x-icon name="prev" /></button>
                            <button type="button" class="grid size-16 place-items-center rounded-full bg-accent text-on-accent transition active:scale-95" @click="$store.player.toggle()" :aria-label="$store.player.playing ? @js(__('Pause')) : @js(__('Play'))">
                                <span x-show="!$store.player.playing"><x-icon name="play" size="28" /></span>
                                <span x-show="$store.player.playing"><x-icon name="pause" size="28" /></span>
                            </button>
                            <button type="button" class="icon-btn" @click="$store.player.next()" aria-label="{{ __('Next song') }}"><x-icon name="next" /></button>
                            <button type="button" class="icon-btn" @click="$store.player.cycleRepeat()" :aria-pressed="($store.player.repeat !== 'off').toString()" aria-label="{{ __('Repeat') }}">
                                <span x-show="$store.player.repeat !== 'one'"><x-icon name="repeat" /></span>
                                <span x-show="$store.player.repeat === 'one'"><x-icon name="repeat-one" /></span>
                            </button>
                            <button type="button" class="icon-btn ml-auto" x-show="$store.player.mode === 'video'" @click="$store.player.setVideoHidden(!$store.player.videoHidden)"
                                    :aria-pressed="(!$store.player.videoHidden).toString()" :title="$store.player.videoHidden ? @js(__('Keep video on screen while browsing')) : @js(__('Hide video while browsing'))"
                                    :aria-label="$store.player.videoHidden ? @js(__('Keep video on screen while browsing')) : @js(__('Hide video while browsing'))">
                                <span x-show="$store.player.videoHidden"><x-icon name="video-off" /></span>
                                <span x-show="!$store.player.videoHidden"><x-icon name="video" /></span>
                            </button>
                            <button type="button" class="icon-btn" :class="$store.player.mode !== 'video' && 'ml-auto'" @click="$store.player.toggleSave($store.player.current)" :aria-pressed="$store.player.isSaved($store.player.current.id).toString()" aria-label="{{ __('Save to library') }}">
                                <span x-show="!$store.player.isSaved($store.player.current.id)"><x-icon name="heart" size="22" /></span>
                                <span x-show="$store.player.isSaved($store.player.current.id)" class="text-accent"><x-icon name="heart-fill" size="22" /></span>
                            </button>
                            <button type="button" class="icon-btn" @click="$store.player.openPicker($store.player.current)" aria-label="{{ __('Add to playlist') }}" title="{{ __('Add to playlist') }}"><x-icon name="playlist-add" size="22" /></button>
                            <button type="button" class="icon-btn" x-show="$store.player.hasDevices()" @click="$store.player.openDevices()" aria-label="{{ __('Play on') }}" title="{{ __('Play on') }}" aria-haspopup="dialog"><x-icon name="devices" size="22" /></button>
                        </div>
                        <p x-show="$store.player.remoteDevice()" class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-accent">
                            <span class="flex items-center gap-2"><x-icon name="devices" size="16" /> {{ __('Playing on') }} <span class="font-semibold" x-text="$store.player.remoteDevice()?.name"></span></span>
                            <button type="button" class="font-semibold underline underline-offset-2 disabled:opacity-60" :disabled="$store.player.deviceBusy" @click="$store.player.pullFrom($store.player.remoteDevice()?.id, true)">{{ __('Play here') }}</button>
                        </p>
                    </div>

                    <div class="flex gap-2" role="tablist" aria-label="{{ __('Panel') }}">
                        <button type="button" role="tab" class="btn h-9 px-4 text-sm" :class="$store.player.panel === 'lyrics' ? 'btn-accent' : 'btn-ghost'" :aria-selected="($store.player.panel === 'lyrics').toString()" @click="$store.player.openPanel('lyrics')">{{ __('Lyrics') }}</button>
                        <button type="button" role="tab" class="btn h-9 px-4 text-sm" :class="$store.player.panel === 'queue' ? 'btn-accent' : 'btn-ghost'" :aria-selected="($store.player.panel === 'queue').toString()" @click="$store.player.openPanel('queue')">{{ __('Queue') }}</button>
                    </div>

                    {{-- Lyrics follow the song inside their own box; scrolling them stops that until "Sync lyrics". --}}
                    <div x-show="$store.player.panel === 'lyrics'" role="tabpanel" class="relative flex min-h-0 flex-col lg:flex-1">
                        <div x-ref="lyricsBox" tabindex="0" aria-label="{{ __('Lyrics') }}"
                             class="relative h-[55dvh] min-h-48 overflow-y-auto overscroll-contain pr-2 lg:h-auto lg:min-h-0 lg:flex-1"
                             x-effect="$store.player.lyricsFollow; $store.player.activeLine; $store.player.expanded; $store.player.panel; $nextTick(() => $store.player.scrollLyrics($el))"
                             @wheel.passive="$store.player.releaseLyrics()" @touchmove.passive="$store.player.releaseLyrics()"
                             @pointerdown="$event.target === $el && $store.player.releaseLyrics()"
                             @keydown="['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End'].includes($event.key) && $store.player.releaseLyrics()">
                            <p x-show="$store.player.lyrics.loading" class="text-muted">{{ __('Looking for lyrics…') }}</p>
                            <template x-if="!$store.player.lyrics.loading && $store.player.lyrics.synced?.length">
                                <div class="space-y-3 py-[20%] text-2xl font-semibold leading-snug sm:text-3xl">
                                    <template x-for="(line, i) in $store.player.lyrics.synced" :key="i">
                                        <p class="lyric-line" :data-line="i" :class="i === $store.player.activeLine && 'is-active'" x-text="line[1] || '♪'"></p>
                                    </template>
                                </div>
                            </template>
                            <template x-if="!$store.player.lyrics.loading && !$store.player.lyrics.synced?.length && $store.player.lyrics.plain">
                                <p class="whitespace-pre-line text-lg leading-relaxed text-paper/85" x-text="$store.player.lyrics.plain"></p>
                            </template>
                            <p x-show="!$store.player.lyrics.loading && !$store.player.lyrics.synced?.length && !$store.player.lyrics.plain" class="max-w-prose text-muted">
                                {{ __('Lyrics for this song are not available on LRCLIB yet.') }}
                            </p>
                        </div>
                        <button type="button" x-cloak x-show="!$store.player.lyricsFollow && $store.player.lyrics.synced?.length" x-transition.opacity
                                class="btn btn-accent absolute bottom-3 left-1/2 h-10 -translate-x-1/2 px-4 text-sm shadow-xl"
                                @click="$store.player.syncLyrics($refs.lyricsBox)">
                            <x-icon name="lyrics" size="18" /> {{ __('Sync lyrics') }}
                        </button>
                    </div>

                    <ol x-show="$store.player.panel === 'queue'" role="tabpanel" class="min-h-48 overflow-y-auto pr-2 lg:flex-1">
                        <template x-for="(t, i) in $store.player.queue" :key="t.id + '-' + i">
                            <li class="track-row !grid-cols-[2rem_minmax(0,1fr)_auto]" :class="i === $store.player.index && 'bg-felt-2'">
                                <span class="text-right text-sm tabular-nums text-muted" x-text="i + 1"></span>
                                <button type="button" class="min-w-0 text-left" @click="$store.player.jumpTo(i)">
                                    <span class="block truncate font-semibold" :class="i === $store.player.index && 'text-accent'" x-text="t.title"></span>
                                    <span class="block truncate text-sm text-muted" x-text="t.artist"></span>
                                </button>
                                <button type="button" class="icon-btn" x-show="i !== $store.player.index" @click="$store.player.removeAt(i)" :aria-label="@js(__('Remove :title from the queue')).replace(':title', t.title)"><x-icon name="close" size="16" /></button>
                            </li>
                        </template>
                    </ol>
                </div>
            </div>
        </template>
    </div>

    {{-- Play on: this account's open devices --}}
    <div x-cloak x-show="$store.player.devicesOpen" x-transition.opacity.duration.150ms
         class="fixed inset-0 z-[70] grid place-items-end bg-black/60 p-0 sm:place-items-center sm:p-6"
         @click.self="$store.player.closeDevices()" @keydown.escape.window="$store.player.devicesOpen && $store.player.closeDevices()">
        <div x-trap.noscroll="$store.player.devicesOpen" role="dialog" aria-modal="true" aria-labelledby="devices-title" aria-describedby="devices-hint"
             class="flex max-h-[85dvh] w-full flex-col rounded-t-2xl bg-felt-2 p-5 shadow-2xl ring-1 ring-line sm:max-w-md sm:rounded-2xl">
            <div class="flex items-start justify-between gap-4">
                <h2 id="devices-title" class="font-display text-3xl font-extrabold">{{ __('Choose a device') }}</h2>
                <button type="button" class="icon-btn -mr-2 -mt-1" @click="$store.player.closeDevices()" aria-label="{{ __('Close') }}"><x-icon name="close" /></button>
            </div>
            <p id="devices-hint" class="mt-1 text-sm text-muted">{{ __('Choose where the music plays. Every phone, tablet or computer with Musix open on this account shows up here.') }}</p>

            <ul class="-mx-2 mt-4 overflow-y-auto" :aria-busy="$store.player.deviceBusy.toString()">
                <template x-for="d in $store.player.devices" :key="d.id">
                    <li>
                        <button type="button" class="flex w-full items-center gap-3 rounded-lg px-2 py-2.5 text-left hover:bg-felt-3 disabled:opacity-60"
                                @click="$store.player.playOn(d)" :disabled="$store.player.deviceBusy" :aria-current="d.active ? 'true' : null">
                            <span class="grid size-10 shrink-0 place-items-center rounded-md" :class="d.active ? 'bg-accent text-on-accent' : 'bg-felt-3 text-muted'">
                                <span x-show="d.kind === 'phone'"><x-icon name="phone" /></span>
                                <span x-show="d.kind === 'tablet'"><x-icon name="tablet" /></span>
                                <span x-show="d.kind === 'computer'"><x-icon name="computer" /></span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold" :class="d.active && 'text-accent'">
                                    <span x-text="d.name"></span><span x-show="d.self" class="font-normal text-muted"> · {{ __('This device') }}</span>
                                </span>
                                <span class="block truncate text-sm text-muted"
                                      x-text="d.track ? `${d.playing ? @js(__('Playing')) : @js(__('Paused'))}: ${d.track.title} – ${d.track.artist}` : @js(__('Connected'))"></span>
                            </span>
                            <span x-show="d.active" class="text-accent"><x-icon name="volume" /></span>
                        </button>
                    </li>
                </template>
            </ul>
            <p x-show="$store.player.devices.length < 2" class="mt-4 rounded-lg bg-felt-3 p-3 text-sm text-muted">{{ __('Open Musix with this account on another phone, tablet or computer to see it here.') }}</p>
        </div>
    </div>

    {{-- Add to playlist --}}
    <div x-cloak x-show="$store.player.picker.open" x-transition.opacity.duration.150ms
         class="fixed inset-0 z-[70] grid place-items-end bg-black/60 p-0 sm:place-items-center sm:p-6"
         @click.self="$store.player.closePicker()" @keydown.escape.window="$store.player.picker.open && $store.player.closePicker()">
        <div x-trap.noscroll="$store.player.picker.open" role="dialog" aria-modal="true" aria-labelledby="picker-title"
             class="flex max-h-[85dvh] w-full flex-col rounded-t-2xl bg-felt-2 p-5 shadow-2xl ring-1 ring-line sm:max-w-md sm:rounded-2xl">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2 id="picker-title" class="font-display text-3xl font-extrabold">{{ __('Add to playlist') }}</h2>
                    <p class="truncate text-sm text-muted" x-text="$store.player.picker.track ? `${$store.player.picker.track.title} · ${$store.player.picker.track.artist}` : ''"></p>
                </div>
                <button type="button" class="icon-btn -mr-2 -mt-1" @click="$store.player.closePicker()" aria-label="{{ __('Close') }}"><x-icon name="close" /></button>
            </div>

            <form class="mt-5 flex gap-2" @submit.prevent="$store.player.createPlaylist()">
                <label for="picker-new" class="sr-only">{{ __('New playlist name') }}</label>
                <input id="picker-new" type="text" maxlength="80" class="field h-11" placeholder="{{ __('New playlist name') }}" x-model="$store.player.picker.name" :disabled="$store.player.picker.busy" autocomplete="off">
                <button type="submit" class="btn btn-accent h-11 shrink-0" :disabled="$store.player.picker.busy || !$store.player.picker.name.trim()"><x-icon name="plus" size="18" /> {{ __('Create') }}</button>
            </form>
            <p x-show="$store.player.picker.error" class="mt-2 text-sm text-[#f2a38a]" x-text="$store.player.picker.error" role="alert"></p>

            <p x-show="$store.player.picker.loading" class="mt-5 text-sm text-muted">{{ __('Loading your playlists…') }}</p>
            <p x-show="!$store.player.picker.loading && !$store.player.picker.lists.length" class="mt-5 text-sm text-muted">{{ __('No playlists yet. Name one above to make it.') }}</p>
            <ul x-show="!$store.player.picker.loading && $store.player.picker.lists.length" class="-mx-2 mt-4 overflow-y-auto">
                <template x-for="list in $store.player.picker.lists" :key="list.id">
                    <li>
                        <button type="button" class="flex w-full items-center gap-3 rounded-lg px-2 py-2 text-left hover:bg-felt-3 disabled:opacity-60"
                                @click="$store.player.togglePlaylist(list)" :disabled="$store.player.picker.busy" :aria-pressed="list.contains.toString()">
                            <span class="grid size-10 shrink-0 place-items-center rounded-md bg-felt-3 text-muted"><x-icon name="playlist" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold" x-text="list.name"></span>
                                <span class="block text-sm text-muted" x-text="@js(__(':count songs')).replace(':count', list.count)"></span>
                            </span>
                            <span x-show="list.contains" class="text-accent"><x-icon name="check" /></span>
                        </button>
                    </li>
                </template>
            </ul>
        </div>
    </div>
</div>
