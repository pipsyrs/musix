<?php

namespace App\Providers;

use App\Music\Deezer;
use App\Music\Devices;
use App\Music\LyricsService;
use App\Music\YouTubeMatcher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Deezer::class);
        $this->app->singleton(YouTubeMatcher::class);
        $this->app->singleton(LyricsService::class);
        $this->app->singleton(Devices::class);
    }

    public function boot(): void
    {
        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Absolute URLs (canonical, sitemap, OG) never trust the Host header in production.
        if ($this->app->isProduction()) {
            URL::forceRootUrl(config('app.url'));
        }

        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(8)->letters()->numbers()
            ->when($this->app->isProduction(), fn ($rule) => $rule->uncompromised()));

        $by = fn (Request $request) => $request->user()?->id ?: $request->ip();

        RateLimiter::for('play', fn (Request $r) => Limit::perMinute(config('music.play.rate_limit', 60))->by($by($r)));
        RateLimiter::for('lyrics', fn (Request $r) => Limit::perMinute(config('music.lyrics.rate_limit', 30))->by($by($r)));
        RateLimiter::for('library', fn (Request $r) => Limit::perMinute(config('music.library.rate_limit', 60))->by($by($r)));
        RateLimiter::for('devices', fn (Request $r) => Limit::perMinute(config('music.devices.rate_limit', 240))->by($by($r)));
        RateLimiter::for('oauth', fn (Request $r) => Limit::perMinute(20)->by($r->ip()));
    }
}
