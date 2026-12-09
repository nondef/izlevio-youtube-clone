<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\Video;

/** Abone olunan kanal video yayınladı (bkz. NotifySubscribersOfNewVideo) */
class NewVideoNotification extends UserNotification
{
    public function __construct(public Video $video) {}

    protected function preference(): string
    {
        return 'new_videos';
    }

    protected function kind(): string
    {
        return 'new_video';
    }

    public function toArray(User $notifiable): array
    {
        $channel = $this->video->channel;

        return [
            // Burada bildirimi tetikleyen kişi değil kanalın kendisi görünür
            'actor' => [
                'id' => $channel->id,
                'name' => $channel->name,
                'photo' => $channel->channel_photo_url,
            ],
            'video' => self::video($this->video),
        ];
    }
}
