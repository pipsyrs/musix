<div class="flex flex-col gap-12">
    <section class="flex flex-wrap items-center gap-6">
        <span class="grid size-24 shrink-0 place-items-center rounded-full bg-accent font-display text-6xl font-black uppercase text-on-accent sm:size-32 sm:text-7xl" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
        <div class="min-w-0">
            <h1 class="display-mega break-words">{{ $user->name }}</h1>
            <p class="mt-3 text-muted">
                {{ $user->email }}
                @if ($user->hasVerifiedEmail())
                    <span class="ml-1 rounded-full bg-felt-2 px-2 py-0.5 text-xs font-semibold text-paper">{{ __('Verified') }}</span>
                @else
                    <a href="{{ route('verification.notice') }}" wire:navigate class="ml-1 font-semibold text-accent hover:underline">{{ __('Verify your email') }}</a>
                @endif
            </p>
            <p class="mt-1 text-sm text-muted">{{ __('Member since :date', ['date' => $user->created_at?->translatedFormat('F Y')]) }}</p>
        </div>
    </section>

    <div class="grid max-w-2xl grid-cols-2 gap-4">
        <a href="{{ route('library.favorites') }}" wire:navigate class="rounded-2xl bg-felt-2 p-5 hover:bg-felt-3">
            <p class="text-sm text-muted">{{ __('Favorites') }}</p>
            <p class="font-display text-5xl font-black">{{ $favoriteCount }}</p>
        </a>
        <a href="{{ route('library') }}" wire:navigate class="rounded-2xl bg-felt-2 p-5 hover:bg-felt-3">
            <p class="text-sm text-muted">{{ __('Playlists') }}</p>
            <p class="font-display text-5xl font-black">{{ $playlistCount }}</p>
        </a>
    </div>

    <div class="grid gap-12 lg:grid-cols-2">
        <section aria-labelledby="profile-title" class="max-w-xl">
            <h2 id="profile-title" class="section-title">{{ __('Profile') }}</h2>
            <form wire:submit="saveProfile" class="mt-6 flex flex-col gap-5" novalidate>
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-semibold">{{ __('Name') }}</label>
                    <input id="name" type="text" wire:model="name" maxlength="60" autocomplete="name" required class="field" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')<p id="name-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="mb-1.5 block text-sm font-semibold">{{ __('Email') }}</label>
                    <input id="email" type="email" wire:model.live.blur="email" autocomplete="email" required @readonly(! $user->hasPassword()) class="field read-only:opacity-70" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')<p id="email-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                    <p class="mt-1.5 text-sm text-muted">{{ $user->hasPassword() ? __('A new address must be verified again before you can save songs.') : __('Set a password first to change the email of an account that signs in with Google.') }}</p>
                </div>
                @if ($user->hasPassword() && strtolower(trim($email)) !== $user->email)
                    <div>
                        <label for="email_password" class="mb-1.5 block text-sm font-semibold">{{ __('Current password') }}</label>
                        <input id="email_password" type="password" wire:model="email_password" autocomplete="current-password" required class="field" @error('email_password') aria-invalid="true" aria-describedby="email-password-error" @enderror>
                        @error('email_password')<p id="email-password-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                    </div>
                @endif
                <div class="flex items-center gap-4">
                    <button type="submit" class="btn btn-accent" wire:loading.attr="disabled" wire:target="saveProfile">{{ __('Save') }}</button>
                    @if ($profileStatus)<p class="text-sm text-paper" role="status">{{ $profileStatus }}</p>@endif
                </div>
            </form>
        </section>

        <section aria-labelledby="password-title" class="max-w-xl">
            <h2 id="password-title" class="section-title">{{ $user->hasPassword() ? __('Change password') : __('Set a password') }}</h2>
            @unless ($user->hasPassword())
                <p class="mt-2 text-sm text-muted">{{ __('You sign in with Google. A password lets you also sign in with your email.') }}</p>
            @endunless
            <form wire:submit="savePassword" class="mt-6 flex flex-col gap-5" novalidate>
                @if ($user->hasPassword())
                    <div>
                        <label for="current_password" class="mb-1.5 block text-sm font-semibold">{{ __('Current password') }}</label>
                        <input id="current_password" type="password" wire:model="current_password" autocomplete="current-password" required class="field" @error('current_password') aria-invalid="true" aria-describedby="current-password-error" @enderror>
                        @error('current_password')<p id="current-password-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                    </div>
                @endif
                <div>
                    <label for="password" class="mb-1.5 block text-sm font-semibold">{{ __('New password') }}</label>
                    <input id="password" type="password" wire:model="password" autocomplete="new-password" required class="field" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                    @error('password')<p id="password-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="mb-1.5 block text-sm font-semibold">{{ __('Confirm new password') }}</label>
                    <input id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" required class="field">
                </div>
                <div class="flex items-center gap-4">
                    <button type="submit" class="btn btn-accent" wire:loading.attr="disabled" wire:target="savePassword">{{ $user->hasPassword() ? __('Change password') : __('Set password') }}</button>
                    @if ($passwordStatus)<p class="text-sm text-paper" role="status">{{ $passwordStatus }}</p>@endif
                </div>
            </form>
        </section>
    </div>

    <p class="max-w-prose border-t border-line pt-8 text-sm text-muted">{{ __('The home page suggests music from the songs you play and save, the artists you search for, and the albums and genres you open. Only you can see this.') }}</p>
</div>
