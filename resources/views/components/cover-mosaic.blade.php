@props(['covers' => [], 'icon' => 'playlist', 'overlay' => false, 'alt' => ''])
{{-- A list's cover, split by how many different song covers it holds (at most four, picked at random):
     1 = full, 2 = two halves, 3 = one large + two stacked, 4 = a 2x2 grid. --}}
@php
    $picked = collect($covers)->filter()->unique()->shuffle()->take(4)->values();
    $count = $picked->count();
    $layout = [0 => 'place-items-center', 1 => '', 2 => 'grid-cols-2 grid-rows-1', 3 => 'grid-cols-2 grid-rows-2', 4 => 'grid-cols-2 grid-rows-2'][$count];
    $size = $count === 1 ? 256 : 128;
@endphp
<div {{ $attributes->merge(['class' => "relative grid aspect-square overflow-hidden rounded-[3px] bg-felt-2 text-muted shadow-[0_0.75rem_1.5rem_rgb(0_0_0/0.35)] $layout"]) }}
     @if ($alt) role="img" aria-label="{{ $alt }}" @endif>
    @forelse ($picked as $i => $cover)
        <img src="{{ $cover }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
             @class(['size-full min-h-0 object-cover', 'row-span-2' => $count === 3 && $i === 0, 'opacity-70' => $overlay])>
    @empty
        @unless ($overlay)<x-icon :name="$icon" size="44" />@endunless
    @endforelse
    @if ($overlay)
        <span class="absolute inset-0 grid place-items-center bg-felt/30 text-paper"><x-icon :name="$icon" size="44" /></span>
    @endif
</div>
