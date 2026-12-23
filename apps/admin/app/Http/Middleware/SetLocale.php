<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panelin dili: "locale" çerezi (yönetici seçti) → tarayıcının dili → Türkçe.
 * Livewire isteklerinde de çalışsın diye panelde kalıcı ara katman olarak kayıtlı.
 */
class SetLocale
{
    public const string COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(self::resolve($request));

        return $next($request);
    }

    public static function resolve(Request $request): string
    {
        $supported = self::supported();
        $chosen = $request->cookie(self::COOKIE);

        if (is_string($chosen) && in_array($chosen, $supported, true)) {
            return $chosen;
        }

        return $request->getPreferredLanguage($supported) ?? $supported[0];
    }

    /** @return list<string> */
    public static function supported(): array
    {
        return config('app.supported_locales', ['tr']);
    }
}
