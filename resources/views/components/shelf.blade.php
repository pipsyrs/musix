@props(['lists', 'title', 'id'])
@if (count($lists))
    <section aria-labelledby="{{ $id }}">
        <h2 id="{{ $id }}" class="section-title mb-6">{{ $title }}</h2>
        <div class="scroll-x -mx-4 gap-6 px-4 pb-4 sm:mx-0 sm:px-0">
            @foreach ($lists as $list)
                <x-sleeve :playlist="$list" wire:key="{{ $id }}-{{ $list->id }}" />
            @endforeach
        </div>
    </section>
@endif
