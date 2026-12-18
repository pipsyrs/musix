<div class="flex flex-col gap-10" x-on:library-changed.window="$wire.$refresh()" x-on:playlists-changed.window="$wire.$refresh()">
    <section>
        <h1 class="display-mega">{{ __('Library') }}</h1>
        <p class="mt-3 text-muted">{{ __('Your favorite songs and the playlists you make.') }}</p>
    </section>

    <section aria-labelledby="collection-title">
        <h2 id="collection-title" class="sr-only">{{ __('Your collection') }}</h2>
        <ul class="grid grid-cols-2 gap-x-5 gap-y-8 sm:grid-cols-3 lg:grid-cols-5 2xl:grid-cols-6">
            <li>
                <a href="{{ route('library.favorites') }}" wire:navigate class="group block">
                    <x-cover-mosaic :covers="$favoriteCovers" icon="heart-fill" :overlay="true" class="!bg-accent" />
                    <p class="mt-3 truncate font-semibold group-hover:underline">{{ __('Favorites') }}</p>
                    <p class="text-sm text-muted">{{ trans_choice(':count song|:count songs', $favoriteCount) }}</p>
                </a>
            </li>

            @foreach ($playlists as $playlist)
                <li wire:key="pl-{{ $playlist->id }}">
                    <a href="{{ $playlist->url() }}" wire:navigate class="group block">
                        <x-cover-mosaic :covers="$playlist->covers ?? []" />
                        <p class="mt-3 truncate font-semibold group-hover:underline">{{ $playlist->name }}</p>
                        <p class="text-sm text-muted">{{ trans_choice(':count song|:count songs', $playlist->tracks_count) }}</p>
                    </a>
                </li>
            @endforeach

            <li>
                <form wire:submit="createPlaylist" class="flex aspect-square flex-col justify-end gap-2 rounded-[3px] p-3 ring-1 ring-inset ring-line" novalidate>
                    <x-icon name="plus" size="32" class="mb-auto text-muted" />
                    <label for="new-playlist" class="text-sm font-semibold">{{ __('New playlist') }}</label>
                    <input id="new-playlist" type="text" wire:model="name" maxlength="80" required placeholder="{{ __('Name') }}" class="field h-10 px-3 text-sm" @error('name') aria-invalid="true" aria-describedby="new-playlist-error" @enderror>
                    <button type="submit" class="btn btn-accent h-9 justify-center text-sm" wire:loading.attr="disabled" wire:target="createPlaylist">{{ __('Create') }}</button>
                </form>
                @error('name')<p id="new-playlist-error" class="mt-2 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
            </li>
        </ul>
    </section>
</div>
