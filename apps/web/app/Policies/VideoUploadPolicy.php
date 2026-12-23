<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VideoUpload;

class VideoUploadPolicy
{
    /** Süren yüklemeyi yalnızca yüklemenin açıldığı kanalın sahibi sürdürür ya da iptal eder */
    public function manage(User $user, VideoUpload $upload): bool
    {
        return $upload->channel_id === $user->channel?->id;
    }
}
