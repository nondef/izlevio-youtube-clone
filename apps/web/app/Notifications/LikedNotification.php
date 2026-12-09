<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;
use App\Models\Video;

/** Video ya da yorum beğenildi; içeriğin sahibine gider */
class LikedNotification extends UserNotification
{
    public function __construct(public Video|Comment $entity, public User $liker) {}

    protected function preference(): string
    {
        return 'likes';
    }

    protected function kind(): string
    {
        return 'like';
    }

    public function toArray(User $notifiable): array
    {
        $isComment = $this->entity instanceof Comment;

        return [
            'actor' => self::actor($this->liker),
            'subject' => $isComment ? 'comment' : 'video',
            // Aynı beğeni için ikinci bildirim gönderilmesin (bkz. VoteController)
            'subject_id' => $this->entity->id,
            'video' => self::video($isComment ? $this->entity->video : $this->entity),
            'comment' => $isComment ? self::comment($this->entity) : null,
        ];
    }
}
