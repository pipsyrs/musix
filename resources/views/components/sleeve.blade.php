@props(['playlist'])
@php
    // Albums: "Single · Artist, 2024", without the parts we do not know. Playlists: number of songs.
    $meta = $playlist->type === 'album'
        ? implode(' · ', array_filter([$playlist->recordLabel(), implode(', ', array_filter([$playlist->owner, $playlist->year]))]))
        : ($playlist->trackCount ? trans_choice(':count song|:count songs', $playlist->trackCount) : '');
@endphp
<a href="{{ $playlist->url() }}" wire:navigate class="sleeve group w-40 sm:w-48">
    <div class="relative">
        <div class="sleeve-disc vinyl" aria-hidden="true"><div class="vinyl-label">
            @if ($playlist->artwork)<img src="{{ $playlist->artwork }}" alt="" loading="lazy" referrerpolicy="no-referrer">@endif
        </div></div>
        <div class="sleeve-art">
            @if ($playlist->artwork)
                <img src="{{ $playlist->artwork }}" alt="" width="192" height="192" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="size-full object-cover">
            @else
                <div class="grid size-full place-items-center p-4 text-center font-display text-2xl font-extrabold text-muted">{{ $playlist->name }}</div>
            @endif
        </div>
    </div>
    <p class="mt-3 truncate font-semibold group-hover:underline">{{ $playlist->name }}</p>
    <p class="truncate text-sm text-muted">{{ $meta }}</p>
</a>
