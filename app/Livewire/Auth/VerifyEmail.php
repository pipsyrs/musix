<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

class VerifyEmail extends Component
{
    public bool $sent = false;

    public function mount(): void
    {
        if (auth()->user()->hasVerifiedEmail()) {
            $this->redirect(route('home'), navigate: false);
        }
    }

    public function resend(): void
    {
        $user = auth()->user();
        $key = 'verify-email:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->addError('resend', __('Please wait :seconds seconds before asking again.', ['seconds' => RateLimiter::availableIn($key)]));

            return;
        }

        RateLimiter::hit($key, 600);
        $user->sendEmailVerificationNotification();
        $this->sent = true;
    }

    public function render()
    {
        return view('livewire.auth.verify-email')->title(__('Verify your email'));
    }
}
