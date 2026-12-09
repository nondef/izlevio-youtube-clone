<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;

/** Videoya yeni bir ana yorum yazıldı; video sahibine gider */
class NewCommentNotification extends UserNotification
{
    public function __construct(public Comment $comment) {}

    protected function preference(): string
    {
        return 'comments';
    }

    protected function kind(): string
    {
        return 'comment';
    }

    public function toArray(User $notifiable): array
    {
        return [
            'actor' => self::actor($this->comment->user),
            'video' => self::video($this->comment->video),
            'comment' => self::comment($this->comment),
        ];
    }
}
