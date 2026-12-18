<div class="flex flex-col gap-14">
    <section class="relative overflow-hidden rounded-2xl bg-felt-2">
        @if ($artist->cover)
            <img src="{{ $artist->cover }}" alt="" referrerpolicy="no-referrer" class="absolute inset-0 size-full object-cover opacity-30">
            <div class="absolute inset-0 bg-gradient-to-t from-felt via-felt/60 to-transparent"></div>
        @endif
        <div class="relative flex flex-col gap-6 p-6 sm:flex-row sm:items-end sm:p-10">
            <div class="size-36 shrink-0 overflow-hidden rounded-full bg-felt-3 ring-4 ring-felt sm:size-44">
                @if ($artist->avatar)
                    <img src="{{ $artist->avatar }}" alt="{{ __('Photo of :name', ['name' => $artist->name]) }}" width="176" height="176" referrerpolicy="no-referrer" class="size-full object-cover">
                @endif
            </div>
            <div class="min-w-0">
                <h1 class="display-mega break-words">{{ $artist->name }}</h1>
                <p class="mt-3 text-muted">
                    @if ($artist->fans !== null){{ trans_choice(':count fan|:count fans', $artist->fans, ['count' => \Illuminate\Support\Number::format($artist->fans, locale: app()->getLocale())]) }}@endif
                    @if ($artist->albumCount){{ $artist->fans !== null ? ', ' : '' }}{{ trans_choice(':count release|:count releases', $artist->albumCount) }}@endif
                </p>
                <x-play-all :tracks="$tracks" :label="__('Play top songs')" class="mt-5" />
            </div>
        </div>
    </section>

    <section aria-labelledby="tracks-title">
        <h2 id="tracks-title" class="section-title mb-4">{{ __('Top songs') }}</h2>
        <x-track-list :tracks="$tracks">
            <x-slot:empty><p class="text-muted">{{ __('No playable songs from this artist yet.') }}</p></x-slot:empty>
        </x-track-list>
    </section>

    <x-shelf :lists="$albums" :title="__('Discography')" id="albums" />
</div>
