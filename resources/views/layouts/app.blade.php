@php
    $appName = config('app.name');
    $pageTitle = isset($title) && $title !== $appName && ! str_starts_with($title, $appName) ? "{$title} | {$appName}" : ($title ?? $appName);
    $metaDescription = $description ?? __('Listen to official songs from the original artists.');
    $canonical = url()->current();
    $user = auth()->user();
    $boot = [
        'auth' => (bool) $user,
        'verified' => (bool) $user?->hasVerifiedEmail(),
        'saved' => $user?->hasVerifiedEmail() ? $user->savedTrackIds() : [],
        'strings' => __('player'),
        'flash' => session('status'),
        'youtube' => app(\App\Music\YouTubeMatcher::class)->enabled(),
        'urls' => [
            'login' => route('login'),
            'verify' => route('verification.notice'),
            'library' => url('/library/tracks'),
            'lyrics' => url('/lyrics'),
            'play' => url('/play'),
        ],
    ];
    $genres = \App\Livewire\Concerns\UsesMusic::genres();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="theme-color" content="#17261f">
    <meta property="og:site_name" content="{{ $appName }}">
    <meta property="og:type" content="{{ isset($jsonLd['@type']) && $jsonLd['@type'] === 'MusicRecording' ? 'music.song' : 'website' }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    @isset($image)
        <meta property="og:image" content="{{ $image }}">
        <meta name="twitter:card" content="summary_large_image">
    @else
        <meta name="twitter:card" content="summary">
    @endisset
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @isset($jsonLd)
        <script type="application/ld+json" nonce="{{ Vite::cspNonce() }}">@json($jsonLd, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)</script>
    @endisset
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] btn btn-accent">{{ __('Skip to content') }}</a>

    {{-- Mobile header --}}
    <header class="sticky top-0 z-30 flex items-center justify-between gap-2 border-b border-line bg-felt/90 px-4 py-2 backdrop-blur lg:hidden">
        <a href="{{ route('home') }}" wire:navigate class="font-display text-3xl font-black tracking-tight">musix</a>
        <nav class="flex items-center gap-1" aria-label="{{ __('Main navigation') }}">
            <x-locale-switch class="mr-1" />
            <a href="{{ route('search') }}" wire:navigate class="icon-btn" aria-label="{{ __('Search') }}"><x-icon name="search" /></a>
            <a href="{{ route('library') }}" wire:navigate class="icon-btn" aria-label="{{ __('Library') }}"><x-icon name="library" /></a>
            @guest
                <a href="{{ route('login') }}" class="icon-btn" aria-label="{{ __('Sign in') }}"><x-icon name="user" /></a>
            @endguest
        </nav>
    </header>

    <div class="lg:grid lg:grid-cols-[15rem_minmax(0,1fr)]">
        {{-- Desktop rail --}}
        <aside class="sticky top-0 hidden h-dvh flex-col gap-8 overflow-y-auto border-r border-line px-4 pb-[calc(var(--player-h)+1.5rem)] pt-6 lg:flex">
            <a href="{{ route('home') }}" wire:navigate class="px-3 font-display text-5xl font-black leading-none tracking-tight">musix</a>

            <nav class="flex flex-col gap-1" aria-label="{{ __('Main navigation') }}">
                <a href="{{ route('home') }}" wire:navigate wire:current.exact="is-current" class="nav-link"><x-icon name="home" /> {{ __('Home') }}</a>
                <a href="{{ route('search') }}" wire:navigate wire:current="is-current" class="nav-link"><x-icon name="search" /> {{ __('Search') }}</a>
                <a href="{{ route('library') }}" wire:navigate wire:current="is-current" class="nav-link"><x-icon name="library" /> {{ __('Library') }}</a>
            </nav>

            <nav class="flex flex-col gap-0.5" aria-labelledby="rail-genres">
                <h2 id="rail-genres" class="px-3 pb-1 font-sans text-sm font-semibold text-muted">{{ __('Genre shelf') }}</h2>
                @foreach ($genres as $slug => $label)
                    <a href="{{ route('genre.show', $slug) }}" wire:navigate wire:current="is-current" class="nav-link py-1.5 text-sm">{{ $label }}</a>
                @endforeach
            </nav>

            <div class="mt-auto border-t border-line pt-4">
                <x-locale-switch class="mx-3 mb-4 w-fit" />
                @auth
                    <p class="truncate px-3 text-sm text-muted">{{ __('Signed in as') }} <span class="text-paper">{{ $user->name }}</span></p>
                    @unless ($user->hasVerifiedEmail())
                        <a href="{{ route('verification.notice') }}" wire:navigate class="nav-link text-sm text-accent">{{ __('Verify your email') }}</a>
                    @endunless
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="nav-link w-full text-sm"><x-icon name="logout" size="18" /> {{ __('Sign out') }}</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-accent w-full justify-center">{{ __('Sign in') }}</a>
                    <a href="{{ route('register') }}" class="nav-link mt-1 justify-center text-sm">{{ __('Create account') }}</a>
                @endauth
            </div>
        </aside>

        <main id="main" class="min-w-0 px-4 pb-[calc(var(--player-h)+3rem)] pt-6 sm:px-8 lg:px-12 lg:pt-10">
            {{ $slot }}
        </main>
    </div>

    @persist('player')
        @include('partials.player')
    @endpersist

    <script type="application/json" id="musix-boot">@json($boot)</script>
    @livewireScriptConfig
</body>
</html>
