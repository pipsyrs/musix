@props(['lists', 'title', 'id', 'note' => null])
@if (count($lists))
    <section aria-labelledby="{{ $id }}">
        <div class="mb-6">
            <h2 id="{{ $id }}" class="section-title">{{ $title }}</h2>
            @if ($note)<p class="mt-2 text-muted">{{ $note }}</p>@endif
        </div>
        <div class="scroll-x -mx-4 gap-6 px-4 pb-4 sm:mx-0 sm:px-0">
            @foreach ($lists as $list)
                <x-sleeve :playlist="$list" wire:key="{{ $id }}-{{ $list->id }}" />
            @endforeach
        </div>
    </section>
@endif
