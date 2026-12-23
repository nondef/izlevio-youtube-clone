<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/**
 * Arayüz dilini değiştirir. Giriş yapan kullanıcıda hesaba (diğer cihazlar ve e-postalar da
 * bu dili kullanır), herkeste çereze yazılır (çıkış yapınca da aynı dil kalsın).
 */
class LocaleController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(SetLocale::supported())],
        ]);

        $request->user()?->forceFill(['locale' => $data['locale']])->save();

        Cookie::queue(SetLocale::COOKIE, $data['locale'], 60 * 24 * 365);

        return back();
    }
}
