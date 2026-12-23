<?php

namespace App\Observers;

use App\Enums\TranscodeStatus;
use App\Events\PublicVideosChanged;
use App\Events\StudioVideoChanged;
use App\Jobs\NotifySubscribersOfNewVideo;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Video;
use App\Support\WordFilter;

class VideoObserver
{
    /**
     * Handle the Video "created" event.
     */
    public function created(Video $video): void
    {
        StudioVideoChanged::broadcastQuietly(new StudioVideoChanged($video, 'created'));

        // Yayın için yüklenen (henüz boş) deneme ilişkisi, hemen ardından açılan denemeyi gizlemesin
        $video->unsetRelation('latestTranscode');
    }

    /**
     * Handle the Video "updated" event.
     */
    public function updated(Video $video): void
    {
        $changes = array_intersect(array_keys($video->getChanges()), StudioVideoChanged::WATCHED);

        if ($changes) {
            StudioVideoChanged::broadcastQuietly(new StudioVideoChanged($video, 'updated', $changes));
        }

        // Sitede görünürlüğü değiştiyse (yayınlandı / gizlendi) açık sayfalar yenilenir
        $wasPublic = $video->getOriginal('is_published') && $video->getOriginal('playable_at') && ! $video->getOriginal('blocked_at');

        if ($wasPublic !== $video->isPublic()) {
            PublicVideosChanged::broadcastQuietly(PublicVideosChanged::for($video));
        }

        // İlk kez yayına girdi (izlenebilir oldu ya da yayınlandı): abonelere bildirim.
        // Gizlenip yeniden yayınlanan video ikinci kez bildirilmez.
        if (! $wasPublic && $video->isPublic() && ! $video->subscribers_notified_at) {
            $video->forceFill(['subscribers_notified_at' => now()])->saveQuietly();

            // Güncelleme bir transaction içindeyse (ör. dönüştürme sonucu) iş, kayıt kesinleşince kuyruğa
            // girer; yoksa çalışan videoyu eski haliyle okuyup "yayında değil" diye bildirimi atlayabilir
            NotifySubscribersOfNewVideo::dispatch($video)->afterCommit();
        }
    }

    /**
     * Handle the Video "deleted" event.
     */
    public function deleted(Video $video): void
    {
        StudioVideoChanged::broadcastQuietly(new StudioVideoChanged($video, 'deleted'));

        if ($video->isPublic()) {
            PublicVideosChanged::broadcastQuietly(PublicVideosChanged::for($video));
        }

        // İşlenirken silindi: kanalın kuyruktaki yeri boşaldı, sırada bekleyen videosu gönderilir
        if (in_array($video->latestTranscode?->status, [TranscodeStatus::Queued, TranscodeStatus::Processing], true)) {
            SubmitVideoForTranscoding::dispatch($video->channel_id);
        }
    }

    public function saving(Video $video): void
    {
        if ($video->isDirty('title')) {
            $video->title = WordFilter::mask($video->title);
        }

        if ($video->isDirty('description')) {
            $video->description = WordFilter::mask($video->description);
        }
    }
}
