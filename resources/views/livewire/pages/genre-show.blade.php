<div class="flex flex-col gap-14">
    <section>
        <h1 class="display-mega">{{ $label }}</h1>
        <p class="mt-3 text-lg text-muted">{{ __('The most popular :genre songs right now.', ['genre' => $label]) }}</p>
        <div class="mt-8"><x-genre-crates :genres="$genres" :current="$genre" /></div>
    </section>

    @if ($spotlight)
        {{-- Same draw as the home page, limited to this genre --}}
        @php
            $spotLabel = $spotlight['popular']
                ? __('Often played :genre songs on :app', ['genre' => $label, 'app' => config('app.name')])
                : __('Picked from the :genre chart', ['genre' => $label]);
        @endphp
        <x-spotlight :spot="$spotlight" heading="h2" :label="$spotLabel" />
    @endif

    <x-artist-row :artists="$artists" :title="__(':genre artists', ['genre' => $label])" id="genre-artists" />

    <section aria-labelledby="genre-tracks">
        <h2 id="genre-tracks" class="section-title mb-4">{{ __('Chart') }}</h2>
        <x-track-list :tracks="$tracks">
            <x-slot:empty><p class="max-w-prose text-lg text-muted">{{ __('This shelf is empty right now. The music catalogue may be unreachable; reload in a moment.') }}</p></x-slot:empty>
        </x-track-list>
    </section>
</div>
