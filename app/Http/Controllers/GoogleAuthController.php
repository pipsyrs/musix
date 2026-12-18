<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        return Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect();
    }

    public function callback(): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        try {
            $google = Socialite::driver('google')->user(); // also checks the OAuth state
        } catch (Throwable $e) {
            Log::notice('Google sign-in failed', ['error' => $e->getMessage()]);

            return $this->fail(__('Google sign-in was cancelled or failed. Please try again.'));
        }

        $email = strtolower((string) $google->getEmail());
        if ($email === '' || ($google->user['email_verified'] ?? false) !== true) {
            return $this->fail(__('Your Google account has no verified email address.'));
        }

        $user = User::where('google_id', $google->getId())->first()
            ?? User::where('email', $email)->first();

        if ($user?->isBlocked()) {
            return $this->fail(__('This account has been blocked.'));
        }

        $user ??= new User(['name' => mb_substr($google->getName() ?: strstr($email, '@', true), 0, 60), 'email' => $email]);

        if (! $user->hasVerifiedEmail()) {
            // Google proved the address. A password set by someone who never verified it
            // (account pre-hijacking) must not keep working.
            $user->forceFill(['password' => null, 'email_verified_at' => now()]);
        }
        $user->forceFill(['google_id' => $google->getId()])->save();

        Auth::login($user, remember: true);
        session()->regenerate();

        return redirect()->intended(route('home'));
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->with('status', $message);
    }
}
