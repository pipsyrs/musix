<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::defaults()],
        ];
    }

    public function register(): void
    {
        $this->email = strtolower(trim($this->email));
        $this->name = trim($this->name);

        $key = 'register:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', __('Too many sign-ups from this network. Try again later.'));

            return;
        }

        $data = $this->validate();
        RateLimiter::hit($key, 3600);

        $user = User::create($data);
        event(new Registered($user)); // sends the verification email

        Auth::login($user);
        session()->regenerate();

        $this->redirect(route('verification.notice'), navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.register')->title(__('Create account'));
    }
}
