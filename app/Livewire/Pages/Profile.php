<?php

namespace App\Livewire\Pages;

use App\Livewire\Concerns\UsesMusic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class Profile extends Component
{
    use UsesMusic;

    public string $name = '';

    public string $email = '';

    /** Confirms an email change. */
    public string $email_password = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?string $profileStatus = null;

    public ?string $passwordStatus = null;

    public function mount(): void
    {
        $this->name = auth()->user()->name;
        $this->email = auth()->user()->email;
    }

    public function saveProfile(): void
    {
        $user = auth()->user();
        $this->profileStatus = null;
        $this->name = trim($this->name);
        $this->email = strtolower(trim($this->email));
        $emailChanged = $this->email !== $user->email;

        if ($emailChanged && ! $user->hasPassword()) {
            $this->addError('email', __('Set a password first to change the email of an account that signs in with Google.'));

            return;
        }
        if (! $this->attempt('email_password')) {
            return;
        }

        $data = $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'email_password' => $emailChanged ? ['required', 'string', 'current_password'] : ['nullable'],
        ]);

        $user->name = $data['name'];
        if ($emailChanged) {
            // A new address must be proven again before the account can save music.
            $user->forceFill(['email' => $data['email'], 'email_verified_at' => null]);
        }
        $user->save();

        $this->email_password = '';
        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
            $this->profileStatus = __('Saved. We sent a verification link to your new email address.');
        } else {
            $this->profileStatus = __('Profile saved.');
        }
    }

    public function savePassword(): void
    {
        $user = auth()->user();
        $this->passwordStatus = null;
        if (! $this->attempt('current_password')) {
            return;
        }

        $this->validate([
            'current_password' => $user->hasPassword() ? ['required', 'string', 'current_password'] : ['nullable'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::defaults()],
        ]);

        $user->forceFill(['password' => $this->password, 'remember_token' => Str::random(60)])->save();

        // Sign out every other device that knew the old password.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)
                ->where('id', '!=', session()->getId())->delete();
        }

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->passwordStatus = __('Password changed. Other devices have been signed out.');
    }

    /** Password checks are limited, so a borrowed session cannot guess the password. */
    private function attempt(string $field): bool
    {
        $key = 'profile:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError($field, __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    public function render()
    {
        $user = auth()->user();

        return $this->page(view('livewire.pages.profile', [
            'user' => $user,
            'favoriteCount' => $user->savedTracks()->count(),
            'playlistCount' => $user->playlists()->count(),
        ]), __('Profile'));
    }
}
