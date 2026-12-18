@props(['artists', 'title', 'id'])
@if (count($artists))
    <section aria-labelledby="{{ $id }}">
        <h2 id="{{ $id }}" class="section-title mb-5">{{ $title }}</h2>
        <div class="scroll-x -mx-4 gap-5 px-4 sm:mx-0 sm:px-0">
            @foreach ($artists as $artist)
                <x-artist-card :artist="$artist" wire:key="{{ $id }}-{{ $artist->id }}" />
            @endforeach
        </div>
    </section>
@endif
