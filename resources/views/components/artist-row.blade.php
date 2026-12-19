@props(['artists', 'title', 'id', 'note' => null])
@if (count($artists))
    <section aria-labelledby="{{ $id }}">
        <div class="mb-5">
            <h2 id="{{ $id }}" class="section-title">{{ $title }}</h2>
            @if ($note)<p class="mt-2 text-muted">{{ $note }}</p>@endif
        </div>
        <div class="scroll-x -mx-4 gap-5 px-4 sm:mx-0 sm:px-0">
            @foreach ($artists as $artist)
                <x-artist-card :artist="$artist" wire:key="{{ $id }}-{{ $artist->id }}" />
            @endforeach
        </div>
    </section>
@endif
