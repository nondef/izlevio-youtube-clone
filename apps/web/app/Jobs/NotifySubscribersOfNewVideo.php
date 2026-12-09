<?php

namespace App\Jobs;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Notifications\NewVideoNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Video ilk kez yayına girdiğinde kanalın abonelerine bildirim gönderir (bkz. Video::booted).
 * Abone sayısı çok olabileceği için kullanıcılar parça parça işlenir.
 */
class NotifySubscribersOfNewVideo implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Video $video) {}

    public function handle(): void
    {
        // Kuyrukta beklerken gizlendiyse bildirim gitmez
        if (! $this->video->isPublic()) {
            return;
        }

        User::query()
            ->whereIn('id', Subscription::where('channel_id', $this->video->channel_id)->select('user_id'))
            ->chunkById(500, fn ($users) => Notification::send($users, new NewVideoNotification($this->video)));
    }
}
