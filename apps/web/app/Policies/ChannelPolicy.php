<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\User;

class ChannelPolicy
{
    /**
     * Kanal stüdyosundaki her işlem (ayarlar, yükleme, içerik yönetimi) yalnızca kanal sahibine açıktır.
     */
    public function manage(User $user, Channel $channel): bool
    {
        return $channel->user_id === $user->id;
    }
}
