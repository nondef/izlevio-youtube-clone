<?php

namespace App\Observers;

use App\Enums\TranscodeStatus;
use App\Events\PublicVideosChanged;
use App\Events\StudioVideoChanged;
use App\Jobs\CancelTranscodingJobs;
use App\Jobs\NotifySubscribersOfNewVideo;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Comment;
use App\Models\PlaylistItem;
use App\Models\Report;
use App\Models\Video;
use App\Models\Vote;
use App\Models\WatchLater;
use App\Support\Disks;
use App\Support\WordFilter;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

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

    public function deleting(Video $video): void
    {
        // Dönüştürme satırları cascade ile gidecek; "deleted" kuyruktaki yerin boşalıp boşalmadığını buradan bilir
        $video->load('latestTranscode');

        // Gizlenen yorumlar dahil
        $commentIds = Comment::withHidden()->where('video_id', $video->id)->pluck('id');

        Vote::where('voteable_type', Comment::class)->whereIn('voteable_id', $commentIds)->delete();
        Comment::withHidden()->whereIn('id', $commentIds)->delete();
        // Bekleyen şikayetler kapanır; kayıtlar geçmiş için kalır
        Report::closeFor(Comment::class, $commentIds);
        Report::closeFor(Video::class, [$video->id]);
        $video->votes()->delete();
        $video->watchHistory()->delete();
        WatchLater::where('video_id', $video->id)->delete();
        PlaylistItem::where('video_id', $video->id)->delete();
        $video->tags()->detach();
        // Zildeki bildirimler artık açılamayan bir videoya götürmesin
        DatabaseNotification::where('data->video->id', $video->id)->delete();

        // Dosyalar kayıt kesinleşince silinir: silme bir transaction içindeyse (ör. hesap silme) ve geri
        // alınırsa video kayıtta kalır, dosyaları da yerinde olmalıdır. Transaction yoksa hemen silinir.
        $mediaDirectory = $video->mediaDirectory();
        $rawFile = $video->raw_file_path;

        DB::afterCommit(function () use ($mediaDirectory, $rawFile) {
            // Küçük resimler medya diskinde, HLS çıktısı video diskinde; ikisinde de aynı klasör
            Disks::deleteDirectoryQuietly(Disks::media(), $mediaDirectory);
            Disks::deleteDirectoryQuietly(Disks::videos(), $mediaDirectory);

            if ($rawFile) {
                Disks::deleteQuietly(Disks::rawVideos(), $rawFile);
            }
        });

        // Serviste süren işler durdurulur; yoksa silinen videonun çıktısını herkese açık depolamaya
        // yeniden yazarlar. İkinci temizlik, iptal ulaşmadan yüklenmekte olan son segmentler içindir.
        $openJobs = $video->transcodes()
            ->whereIn('status', [TranscodeStatus::Queued, TranscodeStatus::Processing])
            ->pluck('id')
            ->all();

        if ($openJobs) {
            CancelTranscodingJobs::dispatch($openJobs, $video->mediaDirectory())->afterCommit();
            CancelTranscodingJobs::dispatch([], $video->mediaDirectory())->afterCommit()->delay(now()->addMinutes(2));
        }
    }
}
