<?php

namespace App\Actions\Channels;

use App\Models\Channel;
use App\Support\Disks;

/** Kanal sahibinin yüklediği fotoğrafı siler, yerine otomatik avatar koyar */
class RemoveChannelPhoto
{
    public function __invoke(Channel $channel): void
    {
        if (! $channel->has_custom_photo) {
            return;
        }

        Disks::deleteQuietly(Disks::media(), $channel->photo);

        $channel->forceFill(['photo' => $channel->generatedAvatar()])->save();
    }
}
