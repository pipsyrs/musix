@props(['artist'])
<a href="{{ $artist->url() }}" wire:navigate class="group flex w-32 flex-col items-center gap-3 text-center sm:w-36">
    <div class="aspect-square w-full overflow-hidden rounded-full bg-felt-3 ring-1 ring-line transition group-hover:ring-accent">
        @if ($artist->avatar)
            <img src="{{ $artist->avatar }}" alt="" width="144" height="144" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="size-full object-cover">
        @else
            <div class="grid size-full place-items-center font-display text-4xl font-black text-muted">{{ mb_substr($artist->name, 0, 1) }}</div>
        @endif
    </div>
    <span class="w-full truncate font-semibold">{{ $artist->name }}</span>
</a>
