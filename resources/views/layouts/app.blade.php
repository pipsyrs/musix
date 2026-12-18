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
            'playlists' => url('/library/playlists'),
            'lyrics' => url('/lyrics'),
            'play' => url('/play'),
            'devices' => $user ? url('/devices') : null,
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

    {{-- Top bar --}}
    <header class="sticky top-0 z-30 border-b border-line bg-felt/90 backdrop-blur" x-data="{ menu: false }" @keydown.escape="menu = false">
        <div class="mx-auto flex h-16 max-w-[1600px] items-center gap-2 px-4 sm:px-8 lg:gap-6 lg:px-12">
            <a href="{{ route('home') }}" wire:navigate class="font-display text-4xl font-black leading-none tracking-tight">musix</a>

            <nav class="ml-4 hidden items-center gap-1 lg:flex" aria-label="{{ __('Main navigation') }}">
                <a href="{{ route('home') }}" wire:navigate wire:current.exact="is-current" class="top-link"><x-icon name="home" size="18" /> {{ __('Home') }}</a>
                <a href="{{ route('search') }}" wire:navigate wire:current="is-current" class="top-link"><x-icon name="search" size="18" /> {{ __('Search') }}</a>
                <a href="{{ route('library') }}" wire:navigate wire:current="is-current" class="top-link"><x-icon name="library" size="18" /> {{ __('Library') }}</a>
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false; $refs.genreButton.focus()">
                    <button type="button" x-ref="genreButton" class="top-link" :class="open && 'is-current'" @click="open = !open" :aria-expanded="open.toString()" aria-controls="genre-menu">
                        {{ __('Genre') }} <x-icon name="chevron-down" size="16" />
                    </button>
                    <div id="genre-menu" x-cloak x-show="open" x-transition.opacity.duration.150ms class="menu-panel left-0 grid w-[26rem] grid-cols-2 gap-0.5">
                        @foreach ($genres as $slug => $label)
                            <a href="{{ route('genre.show', $slug) }}" wire:navigate wire:current="is-current" class="menu-item">{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
            </nav>

            <div class="ml-auto flex items-center gap-1 sm:gap-2">
                <x-locale-switch class="hidden sm:flex" />
                <a href="{{ route('search') }}" wire:navigate class="icon-btn lg:hidden" aria-label="{{ __('Search') }}"><x-icon name="search" /></a>

                @auth
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.stop="open = false; $refs.userButton.focus()">
                        <button type="button" x-ref="userButton" class="flex items-center gap-2 rounded-full p-1 pr-2 hover:bg-felt-2" @click="open = !open" :aria-expanded="open.toString()" aria-controls="user-menu" aria-label="{{ __('Account menu') }}">
                            <span class="grid size-8 place-items-center rounded-full bg-accent font-display text-lg font-black uppercase text-on-accent" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
                            <span class="hidden max-w-[10rem] truncate text-sm font-semibold md:block">{{ $user->name }}</span>
                            <x-icon name="chevron-down" size="16" class="hidden text-muted md:block" />
                        </button>
                        <div id="user-menu" x-cloak x-show="open" x-transition.opacity.duration.150ms class="menu-panel right-0 w-64">
                            <p class="truncate px-3 pb-2 pt-1 text-sm text-muted">{{ $user->email }}</p>
                            <a href="{{ route('profile') }}" wire:navigate class="menu-item"><x-icon name="user" size="18" /> {{ __('Profile') }}</a>
                            <a href="{{ route('library') }}" wire:navigate class="menu-item"><x-icon name="library" size="18" /> {{ __('Library') }}</a>
                            @unless ($user->hasVerifiedEmail())
                                <a href="{{ route('verification.notice') }}" wire:navigate class="menu-item text-accent">{{ __('Verify your email') }}</a>
                            @endunless
                            <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-line pt-1">
                                @csrf
                                <button type="submit" class="menu-item w-full"><x-icon name="logout" size="18" /> {{ __('Sign out') }}</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('register') }}" class="hidden px-2 text-sm font-semibold text-muted hover:text-paper md:block">{{ __('Create account') }}</a>
                    <a href="{{ route('login') }}" class="btn btn-accent h-10 px-4">{{ __('Sign in') }}</a>
                @endauth

                <button type="button" class="icon-btn lg:hidden" @click="menu = !menu" :aria-expanded="menu.toString()" aria-controls="mobile-menu" aria-label="{{ __('Menu') }}">
                    <span x-show="!menu"><x-icon name="menu" /></span>
                    <span x-cloak x-show="menu"><x-icon name="close" /></span>
                </button>
            </div>
        </div>

        {{-- Small screens: the same links in a drop-down sheet --}}
        <nav id="mobile-menu" x-cloak x-show="menu" x-transition.opacity.duration.150ms class="max-h-[calc(100dvh-4rem)] overflow-y-auto border-t border-line px-4 pb-6 pt-3 sm:px-8 lg:hidden" aria-label="{{ __('Main navigation') }}">
            <div class="flex flex-col gap-0.5">
                <a href="{{ route('home') }}" wire:navigate wire:current.exact="is-current" class="nav-link"><x-icon name="home" /> {{ __('Home') }}</a>
                <a href="{{ route('search') }}" wire:navigate wire:current="is-current" class="nav-link"><x-icon name="search" /> {{ __('Search') }}</a>
                <a href="{{ route('library') }}" wire:navigate wire:current="is-current" class="nav-link"><x-icon name="library" /> {{ __('Library') }}</a>
                @auth
                    <a href="{{ route('profile') }}" wire:navigate wire:current="is-current" class="nav-link"><x-icon name="user" /> {{ __('Profile') }}</a>
                @endauth
            </div>
            <h2 class="px-3 pb-1 pt-5 font-sans text-sm font-semibold text-muted">{{ __('Genre shelf') }}</h2>
            <div class="grid grid-cols-2 gap-0.5 sm:grid-cols-3">
                @foreach ($genres as $slug => $label)
                    <a href="{{ route('genre.show', $slug) }}" wire:navigate wire:current="is-current" class="nav-link py-1.5 text-sm">{{ $label }}</a>
                @endforeach
            </div>
            <x-locale-switch class="mx-3 mt-5 w-fit sm:hidden" />
        </nav>
    </header>

    <main id="main" class="mx-auto min-w-0 max-w-[1600px] px-4 pb-[calc(var(--player-h)+var(--remote-h)+3rem)] pt-6 sm:px-8 lg:px-12 lg:pt-10">
        {{ $slot }}
    </main>

    @persist('player')
        @include('partials.player')
    @endpersist

    <script type="application/json" id="musix-boot">@json($boot)</script>
    @livewireScriptConfig
</body>
</html>
