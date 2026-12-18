<div class="flex flex-col gap-12">
    <section class="grid gap-8 md:grid-cols-[minmax(0,18rem)_minmax(0,1fr)] md:items-end md:gap-12">
        <div class="sleeve-art aspect-square max-w-[18rem] overflow-hidden rounded-[3px] bg-felt-2 shadow-[0_2rem_4rem_rgb(0_0_0/0.5)]">
            @if ($list->artwork)
                <img src="{{ $list->artwork }}" alt="{{ __('Cover of :name', ['name' => $list->name]) }}" width="288" height="288" referrerpolicy="no-referrer" class="size-full object-cover">
            @endif
        </div>
        <div class="min-w-0">
            <h1 class="display-mega break-words">{{ $list->name }}</h1>
            <p class="mt-3 text-muted">
                {{ $list->type === 'album' ? __('Album') : __('Playlist') }}
                @if ($list->owner)
                    {{ __('by') }}
                    @if ($list->ownerUrl())
                        <a href="{{ $list->ownerUrl() }}" wire:navigate class="font-semibold text-paper hover:underline">{{ $list->owner }}</a>
                    @else
                        {{ $list->owner }}
                    @endif
                @endif
                @if ($list->year), {{ $list->year }}@endif, {{ trans_choice(':count song|:count songs', count($list->tracks)) }}.
            </p>
            <x-play-all :tracks="$list->tracks" class="mt-5" />
        </div>
    </section>

    @if ($list->description)
        <p class="max-w-prose whitespace-pre-line text-paper/85">{{ \Illuminate\Support\Str::limit($list->description, 800) }}</p>
    @endif

    <x-track-list :tracks="$list->tracks">
        <x-slot:empty><p class="text-muted">{{ __('No playable songs here yet.') }}</p></x-slot:empty>
    </x-track-list>
</div>
