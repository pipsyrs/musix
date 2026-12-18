<x-auth-shell :heading="__('Sign in')" :lead="__('Sign in to save songs to your library.')">
    <div class="flex flex-col gap-5">
        <x-flash />
        <x-google-button />
        <form wire:submit="login" class="flex flex-col gap-5" novalidate>
            <div>
                <label for="email" class="mb-1.5 block text-sm font-semibold">{{ __('Email') }}</label>
                <input id="email" type="email" wire:model="email" autocomplete="email" required autofocus class="field" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email')<p id="email-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="mb-1.5 block text-sm font-semibold">{{ __('Password') }}</label>
                <input id="password" type="password" wire:model="password" autocomplete="current-password" required class="field" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                @error('password')<p id="password-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm text-muted">
                <input type="checkbox" wire:model="remember" class="size-4 accent-[var(--accent)]"> {{ __('Remember me on this device') }}
            </label>
            <button type="submit" class="btn btn-accent h-12 justify-center" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="login">{{ __('Sign in') }}</span>
                <span wire:loading wire:target="login">{{ __('Checking…') }}</span>
            </button>
            <p class="text-sm text-muted">{{ __('No account yet?') }} <a href="{{ route('register') }}" wire:navigate class="font-semibold text-paper underline">{{ __('Create account') }}</a></p>
        </form>
    </div>
</x-auth-shell>
