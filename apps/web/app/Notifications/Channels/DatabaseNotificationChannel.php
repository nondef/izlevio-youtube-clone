<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * Bildirimi kimin tetiklediği, hangi video ve yorumla ilgili olduğu JSON'un yanında ayrı
 * sütunlara da yazılır (actor_id, video_id, comment_id): silme ve görünürlük sorguları
 * JSON içinde değil, indeksli sütunlarda arar. Arayüz hâlâ "data"yı okur.
 */
class DatabaseNotificationChannel extends DatabaseChannel
{
    protected function buildPayload($notifiable, Notification $notification)
    {
        $payload = parent::buildPayload($notifiable, $notification);
        $data = $payload['data'];

        return [
            ...$payload,
            'actor_id' => $data['actor']['id'] ?? null,
            'video_id' => $data['video']['id'] ?? null,
            'comment_id' => $data['comment']['id'] ?? null,
        ];
    }
}
