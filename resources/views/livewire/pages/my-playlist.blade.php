<div class="flex flex-col gap-10" x-on:playlists-changed.window="$wire.$refresh()">
    <section class="grid gap-8 md:grid-cols-[minmax(0,16rem)_minmax(0,1fr)] md:items-end md:gap-12">
        <x-cover-mosaic :covers="$covers" icon="playlist" :alt="__('Cover of :name', ['name' => $playlist->name])" class="max-w-[16rem] shadow-[0_2rem_4rem_rgb(0_0_0/0.5)]" />

        <div class="min-w-0">
            <a href="{{ route('library') }}" wire:navigate class="text-sm font-semibold text-muted hover:text-paper">← {{ __('Library') }}</a>

            @if ($editing)
                <form wire:submit="save" class="mt-3 flex max-w-xl flex-col gap-4" novalidate>
                    <div>
                        <label for="pl-name" class="mb-1.5 block text-sm font-semibold">{{ __('Name') }}</label>
                        <input id="pl-name" type="text" wire:model="name" maxlength="80" required autofocus class="field" @error('name') aria-invalid="true" aria-describedby="pl-name-error" @enderror>
                        @error('name')<p id="pl-name-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="pl-description" class="mb-1.5 block text-sm font-semibold">{{ __('Description') }} <span class="font-normal text-muted">({{ __('optional') }})</span></label>
                        <textarea id="pl-description" wire:model="description" maxlength="300" rows="3" class="field h-auto py-3" @error('description') aria-invalid="true" aria-describedby="pl-description-error" @enderror></textarea>
                        @error('description')<p id="pl-description-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="btn btn-accent" wire:loading.attr="disabled" wire:target="save">{{ __('Save') }}</button>
                        <button type="button" class="btn btn-ghost" wire:click="$set('editing', false)">{{ __('Cancel') }}</button>
                    </div>
                </form>
            @else
                <h1 class="display-mega mt-2 break-words">{{ $playlist->name }}</h1>
                @if ($playlist->description)
                    <p class="mt-3 max-w-prose whitespace-pre-line text-paper/85">{{ $playlist->description }}</p>
                @endif
                <p class="mt-3 text-muted">{{ __('Your playlist') }}, {{ trans_choice(':count song|:count songs', count($tracks)) }}.</p>
                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <x-play-all :tracks="$tracks" wire:key="pl-play-{{ md5(implode(',', array_map(fn ($t) => $t->id, $tracks))) }}" />
                    <button type="button" class="btn btn-ghost" wire:click="edit"><x-icon name="edit" size="18" /> {{ __('Edit') }}</button>
                    <button type="button" class="btn btn-ghost hover:!text-[#f2a38a]" wire:click="delete"
                            wire:confirm="{{ __('Delete the playlist ":name"? The songs stay in the catalogue.', ['name' => $playlist->name]) }}">
                        <x-icon name="trash" size="18" /> {{ __('Delete') }}
                    </button>
                </div>
            @endif
        </div>
    </section>

    <x-track-list :tracks="$tracks" remove-action="removeTrack">
        <x-slot:empty>
            <div class="max-w-md rounded-2xl bg-felt-2 p-8">
                <p class="font-display text-4xl font-extrabold">{{ __('No songs yet') }}</p>
                <p class="mt-2 text-muted">{{ __('Use the playlist button next to any song to add it here.') }}</p>
                <a href="{{ route('search') }}" wire:navigate class="btn btn-accent mt-6">{{ __('Find songs') }}</a>
            </div>
        </x-slot:empty>
    </x-track-list>
</div>
