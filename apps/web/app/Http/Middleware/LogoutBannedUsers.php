<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Oturum açıkken yasaklanan kullanıcı bir sonraki isteğinde çıkış yapar ve nedeni görür.
 * (Yasaklıyken giriş yapılamaz; bkz. FortifyServiceProvider.)
 */
class LogoutBannedUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        // Yasak her istekte yeniden okunur: kullanıcı nesnesi istekler arasında yaşıyorsa (Octane, testler)
        // önceden yüklenmiş eski durum kullanılmasın
        $user = $request->user()?->load('activeBan');

        if (! $user?->isBanned()) {
            return $next($request);
        }

        $message = $user->banMessage();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // axios istekleri (yorum, beğeni…): hata bildirimi olarak gösterilir
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, $message);
        }

        return to_route('login')->with('error', $message);
    }
}
