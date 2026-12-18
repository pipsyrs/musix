@props(['genres', 'current' => null])
<nav class="scroll-x -mx-4 gap-3 px-4 pb-2 sm:mx-0 sm:px-0" aria-label="Genre">
    @foreach ($genres as $slug => $label)
        <a href="{{ route('genre.show', $slug) }}" wire:navigate
           @class(['divider-card w-36 sm:w-40', '!bg-accent !text-on-accent' => $current === $slug])
           @if ($current === $slug) aria-current="page" @endif>
            <span class="font-display text-3xl font-extrabold leading-none">{{ $label }}</span>
        </a>
    @endforeach
</nav>
