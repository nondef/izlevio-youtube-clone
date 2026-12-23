<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     * @param \Illuminate\Http\Request $request
     * @return string|null
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => [
                // Her sayfaya gider; yalnızca arayüzün ihtiyaç duyduğu alanlar
                'user' => fn () => $request->user()?->only('id', 'name', 'email'),
                // Kenar çubuğundaki abonelik listesi (SidebarNav.vue, useSubscription.js): her sayfaya
                // gittiği için kanalın yalnızca listede gösterilen alanları
                'subscriptions' => fn () => $request->user()?->subscribedChannels()
                    ->get(['channels.id', 'channels.name', 'channels.identifier', 'channels.photo'])
                    ->map(fn ($channel) => $channel->only('id', 'name', 'identifier', 'channel_photo_url')),
                'channel' => fn () => $request->user()?->channel?->only('id', 'channel_photo_url', 'name', 'identifier', 'user_id'),
                // Zildeki rozet (NotificationBell.vue)
                'unreadNotifications' => fn () => $request->user()?->visibleNotifications()->whereNull('read_at')->count() ?? 0,
            ],
            // Fortify'ın bilgilendirme mesajları (ör. "Sıfırlama bağlantısı gönderildi")
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                // Uygulama içinde bildirim olarak gösterilen hata (bkz. Toaster.vue)
                'error' => fn () => $request->session()->get('error'),
            ],
            // Arayüz dili (bkz. SetLocale, resources/js/i18n.js)
            'locale' => fn () => app()->getLocale(),
            'locales' => fn () => config('app.supported_locales'),
            'url' => config('app.url'),
            'appName' => config('app.name'),
        ]);
    }
}
