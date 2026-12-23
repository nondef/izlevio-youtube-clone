<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\HasCurrentSessions;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    use HasCurrentSessions;

    public function __invoke(Request $request)
    {
        return inertia('Settings', [
            'sessions' => $this->sessions($request)->all(),
            // Cihaz listesi yalnızca oturumlar veritabanında tutulurken çıkarılabilir (Redis'te
            // kullanıcıya göre aranamaz); diğer oturumları kapatmak her durumda çalışır
            'sessionsListed' => config('session.driver') === 'database',
            'memberSince' => $request->user()->created_at,
            'privacy' => [
                'watchHistoryPaused' => $request->user()->watch_history_paused,
                'historyCount' => $request->user()->watchHistory()->visible()->count(),
            ],
            // Bildirim türü => açık mı (kaydedilmemiş tür açık sayılır)
            'notificationPreferences' => collect(User::NOTIFICATION_TYPES)
                ->mapWithKeys(fn ($type) => [$type => $request->user()->wantsNotification($type)]),
            // Hesap silinirken ne kaybedileceği gösterilir
            'accountSummary' => [
                'videos' => $request->user()->channel?->videos()->count() ?? 0,
                'playlists' => $request->user()->playlists()->count(),
            ],
            'twoFactor' => [
                'enabled' => ! is_null($request->user()->two_factor_secret),
                'confirmed' => ! is_null($request->user()->two_factor_confirmed_at),
            ],
        ]);
    }
}
