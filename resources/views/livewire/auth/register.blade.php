<x-auth-shell :heading="__('Create account')" :lead="__('Free. Your account keeps the songs you save.')">
    <div class="flex flex-col gap-5">
        <x-google-button />
        <form wire:submit="register" class="flex flex-col gap-5" novalidate>
            @foreach ([
                ['name', __('Name'), 'text', 'name'],
                ['email', __('Email'), 'email', 'email'],
                ['password', __('Password'), 'password', 'new-password'],
                ['password_confirmation', __('Repeat password'), 'password', 'new-password'],
            ] as [$field, $label, $type, $auto])
                <div>
                    <label for="{{ $field }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
                    <input id="{{ $field }}" type="{{ $type }}" wire:model="{{ $field }}" autocomplete="{{ $auto }}" required class="field"
                           @if ($loop->first) autofocus @endif
                           @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                    @if ($field === 'password')<p class="mt-1.5 text-xs text-muted">{{ __('At least 8 characters, with letters and numbers.') }}</p>@endif
                    @error($field)<p id="{{ $field }}-error" class="mt-1.5 text-sm text-[#f2a38a]">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <p class="text-xs text-muted">{{ __('We will email you a link to confirm your address.') }}</p>
            <button type="submit" class="btn btn-accent h-12 justify-center" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="register">{{ __('Create account') }}</span>
                <span wire:loading wire:target="register">{{ __('Creating account…') }}</span>
            </button>
            <p class="text-sm text-muted">{{ __('Already have an account?') }} <a href="{{ route('login') }}" wire:navigate class="font-semibold text-paper underline">{{ __('Sign in') }}</a></p>
        </form>
    </div>
</x-auth-shell>
