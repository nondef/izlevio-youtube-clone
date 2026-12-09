<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Site içi bildirimlerin ortak davranışı: veritabanına yazılır ve Reverb ile anında
 * zile düşer (App.Models.User.{id} kanalı). Kullanıcı türü ayarlardan kapattıysa
 * hiç gönderilmez.
 *
 * Bildirim, oluştuğu andaki adları ve başlıkları saklar; liste açılırken
 * her bildirim için ayrı sorgu yapılmaz.
 */
abstract class UserNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // Kuyruktayken yorum ya da video silinirse iş sessizce düşer
    public bool $deleteWhenMissingModels = true;

    /** Ayarlardaki tür (bkz. User::NOTIFICATION_TYPES) */
    abstract protected function preference(): string;

    /** Arayüzün kullandığı kısa ad: comment | reply | like | new_video */
    abstract protected function kind(): string;

    public function via(User $notifiable): array
    {
        return $notifiable->wantsNotification($this->preference()) ? ['database', 'broadcast'] : [];
    }

    /** notifications.type kolonuna sınıf adı yerine kısa ad yazılır */
    public function databaseType(object $notifiable): string
    {
        return $this->kind();
    }

    public function broadcastType(): string
    {
        return $this->kind();
    }

    /** Bildirimi tetikleyen kişi; kanal adı ve fotoğrafıyla görünür */
    protected static function actor(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->channel?->name ?? $user->name,
            'photo' => $user->channel?->channel_photo_url,
        ];
    }

    protected static function video(Video $video): array
    {
        return [
            'id' => $video->id,
            'title' => $video->title,
            'thumbnail' => $video->video_thumbnail,
        ];
    }

    protected static function comment(Comment $comment): array
    {
        return [
            'id' => $comment->id,
            'excerpt' => Str::limit($comment->content, 100),
        ];
    }
}
