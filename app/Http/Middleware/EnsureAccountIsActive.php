<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out an account the moment it is blocked, including remembered sessions. */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isBlocked()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = __('This account has been blocked.');

            return $request->expectsJson()
                ? response()->json(['message' => $message], 403)
                : redirect()->route('login')->with('status', $message);
        }

        return $next($request);
    }
}
