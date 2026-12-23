<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * İsteğin dilini belirler: hesabın dili → "locale" çerezi (misafir) → tarayıcının dili → Türkçe.
 */
class SetLocale
{
    public const string COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(self::resolve($request));
        $request->attributes->set(self::COOKIE, App::getLocale());

        return $next($request);
    }

    /**
     * Rota eşleşmeden oluşan hatalarda (ör. 404) oturum başlamamıştır: hesap okunmaz ($withUser false),
     * çerez şifresiz tutulduğu için (bootstrap/app.php) yine okunabilir.
     */
    public static function resolve(Request $request, bool $withUser = true): string
    {
        $supported = self::supported();

        foreach ([$withUser ? $request->user()?->locale : null, $request->cookie(self::COOKIE)] as $locale) {
            if (is_string($locale) && in_array($locale, $supported, true)) {
                return $locale;
            }
        }

        return $request->getPreferredLanguage($supported) ?? $supported[0];
    }

    /** @return list<string> */
    public static function supported(): array
    {
        return config('app.supported_locales', ['tr']);
    }
}
