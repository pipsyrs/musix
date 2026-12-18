<div class="flex flex-col gap-10" x-on:library-changed.window="$wire.$refresh()">
    <section class="flex flex-wrap items-end justify-between gap-6">
        <div>
            <h1 class="display-mega">{{ __('Library') }}</h1>
            <p class="mt-3 text-muted">
                @if ($saved->total())
                    {{ trans_choice(':count saved song, newest first.|:count saved songs, newest first.', $saved->total()) }}
                @else
                    {{ __('Songs you save will show up here.') }}
                @endif
            </p>
        </div>
        <div class="flex items-center gap-3">
            <x-play-all :tracks="$tracks" wire:key="lib-play-{{ $saved->currentPage() }}-{{ $saved->total() }}" />
            <form method="POST" action="{{ route('logout') }}" class="lg:hidden">
                @csrf
                <button type="submit" class="btn btn-ghost"><x-icon name="logout" size="18" /> {{ __('Sign out') }}</button>
            </form>
        </div>
    </section>

    <x-track-list :tracks="$tracks" :numbered="false">
        <x-slot:empty>
            <div class="max-w-md rounded-2xl bg-felt-2 p-8">
                <p class="font-display text-4xl font-extrabold">{{ __('Nothing here yet') }}</p>
                <p class="mt-2 text-muted">{{ __('Tap the heart on any song to save it here.') }}</p>
                <a href="{{ route('home') }}" wire:navigate class="btn btn-accent mt-6">{{ __('Explore the charts') }}</a>
            </div>
        </x-slot:empty>
    </x-track-list>

    @if ($saved->hasPages())
        <div>{{ $saved->links(data: ['scrollTo' => '#main']) }}</div>
    @endif

    <section aria-labelledby="taste-title" class="max-w-prose border-t border-line pt-8">
        <h2 id="taste-title" class="font-display text-3xl font-extrabold">{{ __('Your recommendations') }}</h2>
        <p class="mt-2 text-sm text-muted">{{ __('The home page suggests music from the songs you play and save, the artists you search for, and the albums and genres you open. Only you can see this.') }}</p>
        @if ($tasteReset)
            <p class="mt-4 text-sm text-paper" role="status">{{ __('Done. Recommendations start fresh from your next song.') }}</p>
        @else
            <button type="button" class="btn btn-ghost mt-4" wire:click="resetTaste" wire:confirm="{{ __('Reset your recommendations? Your saved songs stay.') }}">{{ __('Reset recommendations') }}</button>
        @endif
    </section>
</div>
