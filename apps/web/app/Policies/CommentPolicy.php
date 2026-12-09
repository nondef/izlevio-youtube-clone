<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    /**
     * Yorumu yalnızca yazan kişi düzenleyebilir.
     */
    public function update(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->id;
    }

    /**
     * Yorumu yalnızca videonun sahibi sabitleyebilir ve kalp bırakabilir.
     */
    public function moderate(User $user, Comment $comment): bool
    {
        return $comment->video->channel->user_id === $user->id;
    }

    /**
     * Yorumu yazan kişi ya da videonun sahibi silebilir.
     */
    public function delete(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->id
            || $comment->video->channel->user_id === $user->id;
    }
}
