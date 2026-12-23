<?php

namespace App\Http\Controllers\Interaction;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Üst bardaki zil (NotificationBell.vue). Yeni bildirimler Reverb ile anında gelir;
 * liste açılınca buradan yüklenir.
 */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        // Yorumu gizlenen bildirimler düşer (bkz. User::visibleNotifications)
        $notifications = $request->user()->visibleNotifications()->orderByDesc('id')->cursorPaginate(15);

        $notifications->through(fn (DatabaseNotification $notification) => [
            'id' => $notification->id,
            'type' => $notification->type,
            'data' => $notification->data,
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at,
        ]);

        return [
            'notifications' => $notifications,
            'unread' => $request->user()->visibleNotifications()->whereNull('read_at')->count(),
        ];
    }

    public function read(Request $request, string $notification)
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return response()->noContent();
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function destroy(Request $request, string $notification)
    {
        $request->user()->notifications()->findOrFail($notification)->delete();

        return response()->noContent();
    }
}
