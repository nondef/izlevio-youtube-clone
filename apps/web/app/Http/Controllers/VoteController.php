<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use App\Notifications\LikedNotification;
use Illuminate\Support\Facades\Gate;

class VoteController extends Controller
{
    /**
     * Oyu değiştirir ve güncel özeti döner: {up_votes_count, down_votes_count, user_vote}
     */
    public function store(string $entityId, string $type)
    {
        $entity = Video::find($entityId) ?? Comment::findOrFail($entityId);

        // Gizli videoya ya da onun yorumlarına başkası oy veremez
        abort_unless(Gate::allows('view', $entity instanceof Video ? $entity : $entity->video), 404);

        auth()->user()->toggleVote($entity, $type);

        $entity->loadVoteSummary();

        // Beğeni geri alındıysa (aynı oya tekrar basıldı) bildirim gitmez
        if ($type === 'up' && $entity->userVote?->type === 'up') {
            $this->notifyOwner($entity, auth()->user());
        }

        return [
            'up_votes_count' => $entity->up_votes_count,
            'down_votes_count' => $entity->down_votes_count,
            'user_vote' => $entity->userVote,
        ];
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
            ->where('data->actor->id', $liker->id)
            ->where('data->subject_id', $entity->id)
            ->exists();

        if (! $alreadyNotified) {
            $owner->notify(new LikedNotification($entity, $liker));
        }
    }
}
