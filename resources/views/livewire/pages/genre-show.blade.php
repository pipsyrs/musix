<div class="flex flex-col gap-12">
    <section>
        <h1 class="display-mega">{{ $label }}</h1>
        <p class="mt-3 text-lg text-muted">{{ __('The most popular :genre songs right now.', ['genre' => $label]) }}</p>
        <div class="mt-8"><x-genre-crates :genres="$genres" :current="$genre" /></div>
    </section>

    <x-artist-row :artists="$artists" :title="__(':genre artists', ['genre' => $label])" id="genre-artists" />

    <section aria-labelledby="genre-tracks">
        <div class="mb-4 flex items-end justify-between gap-4">
            <h2 id="genre-tracks" class="section-title">{{ __('Chart') }}</h2>
            <x-play-all :tracks="$tracks" />
        </div>
        <x-track-list :tracks="$tracks">
            <x-slot:empty><p class="max-w-prose text-lg text-muted">{{ __('This shelf is empty right now. The music catalogue may be unreachable; reload in a moment.') }}</p></x-slot:empty>
        </x-track-list>
    </section>
</div>
