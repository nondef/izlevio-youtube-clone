<?php

namespace App\Policies;

use App\Models\Playlist;
use App\Models\User;

class PlaylistPolicy
{
    /**
     * Herkese açık listeyi herkes (misafir de) görebilir; gizli listeyi yalnızca sahibi.
     */
    public function view(?User $user, Playlist $playlist): bool
    {
        return $playlist->is_public || $playlist->user_id === $user?->id;
    }

    /**
     * Listeyi yalnızca sahibi değiştirebilir.
     */
    public function manage(User $user, Playlist $playlist): bool
    {
        return $playlist->user_id === $user->id;
    }
}
