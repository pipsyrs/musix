<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        if (! config('app.security_headers', true)) {
            return $response;
        }

        // Vite dev server (npm run dev) serves scripts and HMR from another origin.
        $dev = Vite::isRunningHot() ? ' '.rtrim(file_get_contents(public_path('hot'))) : '';
        $devWs = $dev ? ' '.preg_replace('#^http#', 'ws', trim($dev)) : '';

        $csp = implode('; ', [
            "default-src 'self'",
            // Alpine (bundled with Livewire) evaluates expressions, hence unsafe-eval.
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval' https://www.youtube.com https://s.ytimg.com{$dev}",
            "style-src 'self' 'unsafe-inline'{$dev}",
            "img-src 'self' data: https:",
            // Previews stream from Deezer's CDN; full tracks play in the YouTube embed.
            "media-src 'self' https: blob:",
            'frame-src https://www.youtube-nocookie.com https://www.youtube.com',
            // Vite's dev client pings the server from a blob worker.
            ...($dev ? ["worker-src 'self' blob:"] : []),
            "font-src 'self'{$dev}",
            "connect-src 'self'{$dev}{$devWs}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);

        $headers = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value, false);
        }

        return $response;
    }
}
