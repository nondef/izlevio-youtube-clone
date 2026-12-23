<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use App\Notifications\CommentReplyNotification;
use App\Notifications\NewCommentNotification;

/**
 * Yorum ya da yanıt yazar ve kime bildirim gideceğine karar verir: yanıtta ana yorumun
 * yazarına, ana yorumda video sahibine (kendine bildirim gitmez).
 */
class PostComment
{
    public function __invoke(User $author, Video $video, string $text, ?string $parentId = null): Comment
    {
        $comment = $author->comments()->create([
            'content' => $text,
            'video_id' => $video->id,
            'comment_id' => $parentId,
        ]);

        $recipient = $comment->comment_id ? $comment->parent->user : $video->channel->user;

        if ($recipient->isNot($author)) {
            $recipient->notify($comment->comment_id
                ? new CommentReplyNotification($comment)
                : new NewCommentNotification($comment));
        }

        return $comment;
    }
}
