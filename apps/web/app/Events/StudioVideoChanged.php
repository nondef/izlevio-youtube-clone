<?php

namespace App\Events;

use App\Models\Video;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Kanal sahibine giden canlı güncelleme: video oluşturuldu, işleme durumu/yüzdesi
 * değişti ya da silindi. Yükleme paneli, İçerik ve Stüdyo sayfaları bunu dinler.
 *
 * ShouldBroadcastNow: Laravel tarafında kuyruk çalışanı olmadığı için yayın hemen yapılır.
 */
class StudioVideoChanged implements ShouldBroadcastNow
{
    use BroadcastsQuietly;

    /** Değişince yayın yapılan alanlar */
    public const array WATCHED = ['title', 'is_published', 'playable_at', 'thumbnail', 'duration'];

    public array $payload;

    /**
     * @param  'created'|'updated'|'deleted'  $type
     * @param  string[]  $changes  güncellemede değişen alanlar
     */
    public function __construct(public Video $video, string $type, array $changes = [])
    {
        // Durum sorgusunun (UploadController::show) döndürdüğüyle aynı alanlar
        $this->payload = [
            'type' => $type,
            'changes' => array_values($changes),
            ...$video->only(['id', 'title', 'is_published', ...Video::TRANSCODE_ATTRIBUTES, 'playable_at', 'video_thumbnail', 'duration']),
        ];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("studio.{$this->video->channel_id}");
    }

    public function broadcastAs(): string
    {
        return 'video.changed';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
