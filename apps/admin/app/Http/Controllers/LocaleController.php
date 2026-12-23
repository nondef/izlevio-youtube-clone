<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;

/**
 * Panelin dilini değiştirir; seçim bir yıl çerezde kalır.
 */
class LocaleController extends Controller
{
    public function __invoke(string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, SetLocale::supported(), true), 404);

        Cookie::queue(SetLocale::COOKIE, $locale, 60 * 24 * 365);

        return back(fallback: '/admin');
    }
}
