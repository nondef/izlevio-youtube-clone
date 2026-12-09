<?php

namespace App\Events;

use App\Models\Comment;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Bir videoya yorum ya da yanıt eklendi veya silindi. Açık video sayfaları
 * "N yeni yorum" butonunu gösterir, sayıları günceller. Herkese açık kanal:
 * yorumun içeriği gitmez, sayfa yeni yorumları kendi isteğiyle alır.
 */
class CommentsChanged implements ShouldBroadcastNow
{
    use BroadcastsQuietly;

    /**
     * @param  string  $action  created | deleted
     */
    public function __construct(
        public string $action,
        public string $videoId,
        public string $commentId,
        public ?string $parentId,
        public string $userId,
    ) {}

    public static function for(Comment $comment, string $action): static
    {
        return new static($action, $comment->video_id, $comment->id, $comment->comment_id, $comment->user_id);
    }

    public function broadcastOn(): Channel
    {
        return new Channel("videos.{$this->videoId}.comments");
    }

    public function broadcastAs(): string
    {
        return 'comments.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'comment_id' => $this->commentId,
            'parent_id' => $this->parentId,
            'user_id' => $this->userId,
        ];
    }
}
