<x-auth-shell :heading="__('Check your inbox')" :lead="__('We sent a confirmation link to :email. Open it to finish creating your account.', ['email' => auth()->user()->email])">
    <div class="flex flex-col gap-5">
        <p class="text-sm text-muted">{{ __('You can listen right away. Saving songs to your library unlocks once your email is verified.') }}</p>
        @if ($sent)
            <p class="rounded-xl bg-felt-2 p-4 text-sm text-paper" role="status">{{ __('A new link is on its way.') }}</p>
        @endif
        @error('resend')<p class="text-sm text-[#f2a38a]" role="alert">{{ $message }}</p>@enderror
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" wire:click="resend" class="btn btn-accent h-12" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="resend">{{ __('Send the link again') }}</span>
                <span wire:loading wire:target="resend">{{ __('Sending…') }}</span>
            </button>
            <a href="{{ route('home') }}" wire:navigate class="btn btn-ghost h-12">{{ __('Start listening') }}</a>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="text-sm text-muted underline hover:text-paper">{{ __('Wrong email? Sign out') }}</button>
        </form>
    </div>
</x-auth-shell>
