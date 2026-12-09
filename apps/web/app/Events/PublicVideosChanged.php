<?php

namespace App\Events;

use App\Models\Video;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Bir video sitede görünür oldu ya da kaldırıldı (yayınlandı, gizlendi, silindi).
 * Açık olan ana sayfa ve kanal sayfaları listelerini yeniler. Herkese açık kanal:
 * yalnızca video ve kanal kimliği gider, gerisi sayfanın kendi isteğiyle alınır.
 */
class PublicVideosChanged implements ShouldBroadcastNow
{
    use BroadcastsQuietly;

    public function __construct(public string $videoId, public string $channelId) {}

    public static function for(Video $video): static
    {
        return new static($video->id, $video->channel_id);
    }

    public function broadcastOn(): Channel
    {
        return new Channel('videos');
    }

    public function broadcastAs(): string
    {
        return 'videos.changed';
    }

    public function broadcastWith(): array
    {
        return ['video_id' => $this->videoId, 'channel_id' => $this->channelId];
    }
}
