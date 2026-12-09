<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;

/** Bir yoruma yanıt yazıldı; yanıtlanan yorumun sahibine gider */
class CommentReplyNotification extends UserNotification
{
    public function __construct(public Comment $reply) {}

    protected function preference(): string
    {
        return 'replies';
    }

    protected function kind(): string
    {
        return 'reply';
    }

    public function toArray(User $notifiable): array
    {
        return [
            'actor' => self::actor($this->reply->user),
            'video' => self::video($this->reply->video),
            'comment' => self::comment($this->reply),
        ];
    }
}
