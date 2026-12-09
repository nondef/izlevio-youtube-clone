<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sayfalar yalnızca bu sitenin içinde çerçeveye alınabilir. Yoksa başka bir site oturumu açık kullanıcının
 * sayfasını görünmez bir çerçeveye koyup tıklamaları (abone ol, sil, ayarlar) kendi düğmelerinin altına
 * denk getirebilir (clickjacking).
 *
 * Çerçeve kuralını kendisi belirleyen yanıtlara (her siteye açık /embed oynatıcısı) dokunulmaz.
 */
class DenyFraming
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (str_contains((string) $response->headers->get('Content-Security-Policy'), 'frame-ancestors')) {
            return $response;
        }

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'", false);

        return $response;
    }
}
