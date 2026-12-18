@props(['class' => ''])
{{-- Language toggle: a tiny form per language so it works without JavaScript. --}}
<div {{ $attributes->merge(['class' => "flex items-center rounded-full border border-line p-0.5 text-xs font-semibold {$class}"]) }} role="group" aria-label="{{ __('Language') }}">
    @foreach (config('app.locales') as $locale)
        <form method="POST" action="{{ route('locale', $locale) }}">
            @csrf
            <button type="submit" lang="{{ $locale }}" @class(['rounded-full px-2.5 py-1 uppercase transition', 'bg-paper text-felt' => app()->getLocale() === $locale, 'text-muted hover:text-paper' => app()->getLocale() !== $locale])
                    aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}" aria-label="{{ $locale === 'en' ? 'English' : 'Bahasa Indonesia' }}">{{ $locale }}</button>
        </form>
    @endforeach
</div>
