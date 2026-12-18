<div class="flex flex-col gap-10" x-on:library-changed.window="$wire.$refresh()">
    <section class="flex flex-wrap items-end justify-between gap-6">
        <div>
            <a href="{{ route('library') }}" wire:navigate class="text-sm font-semibold text-muted hover:text-paper">← {{ __('Library') }}</a>
            <h1 class="display-mega mt-2">{{ __('Favorites') }}</h1>
            <p class="mt-3 text-muted">
                @if ($saved->total())
                    {{ trans_choice(':count favorite song, newest first.|:count favorite songs, newest first.', $saved->total()) }}
                @else
                    {{ __('Songs you like will show up here.') }}
                @endif
            </p>
        </div>
        <x-play-all :tracks="$queue" wire:key="fav-play-{{ $saved->total() }}" />
    </section>

    <x-track-list :tracks="$tracks" :numbered="false">
        <x-slot:empty>
            <div class="max-w-md rounded-2xl bg-felt-2 p-8">
                <p class="font-display text-4xl font-extrabold">{{ __('Nothing here yet') }}</p>
                <p class="mt-2 text-muted">{{ __('Tap the heart on any song to add it to your favorites.') }}</p>
                <a href="{{ route('home') }}" wire:navigate class="btn btn-accent mt-6">{{ __('Explore the charts') }}</a>
            </div>
        </x-slot:empty>
    </x-track-list>

    @if ($saved->hasPages())
        <div>{{ $saved->links(data: ['scrollTo' => '#main']) }}</div>
    @endif
</div>
