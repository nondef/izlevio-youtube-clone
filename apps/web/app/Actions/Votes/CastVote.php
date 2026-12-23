<?php

namespace App\Actions\Votes;

use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use App\Notifications\LikedNotification;

/**
 * Oy verir: aynı oya tekrar basılırsa oy geri alınır, farklı oya basılırsa değiştirilir.
 * Beğenide içerik sahibine (bir kez) bildirim gider.
 */
class CastVote
{
    /** @return array{up_votes_count: int, down_votes_count: int, user_vote: ?\App\Models\Vote} güncel özet */
    public function __invoke(User $user, Video|Comment $entity, string $type): array
    {
        $this->toggle($user, $entity, $type);

        $entity->loadVoteSummary($user);

        // Beğeni geri alındıysa (aynı oya tekrar basıldı) bildirim gitmez
        if ($type === 'up' && $entity->userVote?->type === 'up') {
            $this->notifyOwner($entity, $user);
        }

        return [
            'up_votes_count' => $entity->up_votes_count,
            'down_votes_count' => $entity->down_votes_count,
            'user_vote' => $entity->userVote,
        ];
    }

    public function toggle(User $user, Video|Comment $entity, string $type): void
    {
        $vote = $entity->votes()->where('user_id', $user->id)->first();

        if ($vote?->type === $type) {
            $vote->delete();

            return;
        }

        if ($vote) {
            $vote->update(['type' => $type]);

            return;
        }

        // Aynı anda gelen iki istekte ikinci kayıt benzersizlik kuralına takılır;
        // bu durumda mevcut oy alınıp türü güncellenir
        $entity->votes()
            ->createOrFirst(['user_id' => $user->id], ['type' => $type])
            ->update(['type' => $type]);
    }

    /**
     * Beğeni açılıp kapatılıp yeniden açılsa da aynı kişi aynı içerik için tek bildirim gönderir.
     */
    private function notifyOwner(Video|Comment $entity, User $liker): void
    {
        $owner = $entity instanceof Video ? $entity->channel?->user : $entity->user;

        if (! $owner || $owner->is($liker)) {
            return;
        }

        $alreadyNotified = $owner->notifications()
            ->where('type', 'like')
            ->where('actor_id', $liker->id)
            // Video beğenisinde yorum boştur; yorum beğenisinde yorum beğenilen içeriktir
            ->when($entity instanceof Comment,
                fn ($query) => $query->where('comment_id', $entity->id),
                fn ($query) => $query->where('video_id', $entity->id)->whereNull('comment_id'))
            ->exists();

        if (! $alreadyNotified) {
            $owner->notify(new LikedNotification($entity, $liker));
        }
    }
}
