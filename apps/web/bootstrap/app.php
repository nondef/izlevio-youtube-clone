<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutBannedUsers;
use App\Support\ErrorPage;
use App\Support\PageMeta;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sayaçlar cache store'unda (prod'da Redis, testlerde array: her testte sıfırlanır)
        $middleware->throttleApi();

        $middleware->web(append: [
            // Parola değişince ya da "diğer oturumları kapat" kullanılınca diğer cihazlardaki
            // oturumlar kapanır; oturumlar nerede tutulursa tutulsun (Redis, veritabanı) çalışır
            AuthenticateSession::class,
            // Oturumdan sonra (hesabın dili), Inertia'dan önce (paylaşılan "locale")
            \App\Http\Middleware\SetLocale::class,
            HandleInertiaRequests::class,
            // Inertia'dan sonra: yönlendirmesi PUT/PATCH/DELETE isteklerinde 303'e çevrilir
            LogoutBannedUsers::class,
            'throttle:global',
            // Clickjacking'e karşı (embed sayfası kendi kuralını koyar)
            \App\Http\Middleware\DenyFraming::class,
        ]);

        // Dil çerezi gizli değil; şifresiz tutulur ki ara katmanlar çalışmadan oluşan hata sayfaları da okuyabilsin
        $middleware->encryptCookies(except: [\App\Http\Middleware\SetLocale::COOKIE]);

        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Hata sayfaları sitenin tasarımıyla (resources/js/Pages/Error.vue). Bir şey ters
        // giderse (ör. Vite derlemesi yok) Laravel'in hazırladığı Blade yedeği
        // (resources/views/errors) olduğu gibi döner.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            // Yönlendirmeler, axios/JSON istekleri ve geliştirmedeki ayrıntılı 500 ekranı aynen kalır
            if ($status < 400
                || ($request->expectsJson() && ! $request->header('X-Inertia'))
                || ($status >= 500 && $status !== 503 && config('app.debug'))) {
                return $response;
            }

            // SetLocale'den önce oluşan hatalar (rota yok: 404; güvenlik anahtarı: 419) için dil burada seçilir.
            // Hesap yalnızca oturum başladıysa okunur; yoksa çerez ya da tarayıcının dili.
            if (! $request->attributes->has(\App\Http\Middleware\SetLocale::COOKIE)) {
                app()->setLocale(\App\Http\Middleware\SetLocale::resolve(
                    $request,
                    withUser: $request->hasSession() && $request->session()->isStarted(),
                ));
            }

            // Uygulama içindeki form gönderiminde süresi dolan oturum: sayfa kaybolmasın,
            // bildirimle aynı sayfaya dönülür (yeni güvenlik anahtarıyla)
            if ($status === 419 && $request->header('X-Inertia')) {
                return back()->with('error', __('Oturumun süresi dolduğu için işlem yapılamadı. Lütfen tekrar deneyin.'));
            }

            if ($status === 429 && $request->header('X-Inertia') && ! $request->isMethod('GET')) {
                $seconds = $response->headers->get('Retry-After');

                return back()->with('error', is_numeric($seconds)
                    ? trans_choice('Çok fazla deneme yaptınız. :count saniye sonra tekrar deneyin.', (int) $seconds)
                    : __('Çok fazla deneme yaptınız. Biraz sonra tekrar deneyin.'));
            }

            try {
                $retryAfter = $response->headers->get('Retry-After');
                $props = ErrorPage::for($status, is_numeric($retryAfter) ? (int) $retryAfter : null);

                return Inertia::render('Error', $props)
                    ->withViewData(PageMeta::forError($props['title'])->toViewData())
                    ->toResponse($request)
                    ->setStatusCode($status)
                    ->withHeaders(array_filter(['Retry-After' => $retryAfter]));
            } catch (Throwable) {
                return $response;
            }
        });
    })->create();
