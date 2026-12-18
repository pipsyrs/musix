<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;

class LocaleController extends Controller
{
    public function __invoke(string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, config('app.locales'), true), 404);

        Cookie::queue(SetLocale::COOKIE, $locale, 60 * 24 * 365);

        // Only go back to a page of this site.
        $back = url()->previous();
        $sameSite = parse_url($back, PHP_URL_HOST) === request()->getHost();

        return redirect()->to($sameSite ? $back : route('home'));
    }
}
