<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Video;

class VideoPolicy
{
    /**
     * İzleyicilere açık videoyu herkes (misafir de) görür; gizli, henüz işlenmemiş ya da yönetimce
     * kaldırılmış videoyu yalnızca sahibi. Videoyla her etkileşim (izleme, yorum, oy) bununla denetlenir.
     * Başkasına 403 değil 404 dönülür ki video var mı yok mu anlaşılmasın:
     * abort_unless(Gate::allows('view', $video), 404).
     */
    public function view(?User $user, Video $video): bool
    {
        return $video->isPublic() || ($user !== null && $this->manage($user, $video));
    }

    /**
     * Videoyu yalnızca yüklendiği kanalın sahibi yönetebilir.
     */
    public function manage(User $user, Video $video): bool
    {
        return $video->channel->user_id === $user->id;
    }
}
