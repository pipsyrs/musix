<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    protected function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    public function login(): void
    {
        $this->validate();

        $key = 'login:'.Str::transliterate(Str::lower($this->email)).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->reset('password');
            $this->addError('email', __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]));

            return;
        }

        $credentials = ['email' => Str::lower($this->email), 'password' => $this->password];
        if (! Auth::validate($credentials)) {
            RateLimiter::hit($key, 60);
            $this->reset('password');
            $this->addError('email', __('auth.failed'));

            return;
        }

        /** @var User $user */
        $user = Auth::getLastAttempted();
        RateLimiter::clear($key);
        if ($user->isBlocked()) {
            $this->reset('password');
            $this->addError('email', __('This account has been blocked.'));

            return;
        }

        Auth::login($user, $this->remember);
        session()->regenerate();

        // Full reload so the player picks up the signed-in state.
        $this->redirectIntended($user->hasVerifiedEmail() ? route('home') : route('verification.notice'), navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.login')->title(__('Sign in'));
    }
}
