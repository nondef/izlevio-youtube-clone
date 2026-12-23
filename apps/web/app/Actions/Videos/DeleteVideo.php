<?php

namespace App\Actions\Videos;

use App\Enums\TranscodeStatus;
use App\Jobs\CancelTranscodingJobs;
use App\Models\Comment;
use App\Models\Report;
use App\Models\Video;
use App\Models\Vote;
use App\Support\Disks;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/**
 * Videoyu ve ona bağlı her şeyi siler. Videoya yabancı anahtarla bağlı kayıtlar (yorumlar ve
 * yanıtları, izleme geçmişi, daha sonra izle, liste öğeleri, etiketler, dönüştürme denemeleri)
 * cascade ile gider; burada yalnızca anahtarı olmayanlar (polimorfik oylar, bildirimler),
 * şikayetler, dosyalar ve serviste süren işler ele alınır.
 *
 * Videolar her zaman bu action ile silinir; model olayları (VideoObserver) yalnızca yayın yapar.
 */
class DeleteVideo
{
    public function __invoke(Video $video): void
    {
        DB::transaction(function () use ($video) {
            // VideoObserver::deleted kuyruktaki yerin boşalıp boşalmadığını buradan bilir (satırlar cascade ile gider)
            $video->load('latestTranscode');

            // Gizlenen yorumlar dahil
            $commentIds = Comment::withHidden()->where('video_id', $video->id)->pluck('id');

            Vote::where('voteable_type', Comment::class)->whereIn('voteable_id', $commentIds)->delete();
            $video->votes()->delete();
            // Bekleyen şikayetler kapanır; kayıtlar geçmiş için kalır
            Report::closeFor(Comment::class, $commentIds);
            Report::closeFor(Video::class, [$video->id]);
            // Zildeki bildirimler artık açılamayan bir videoya götürmesin
            DatabaseNotification::where('video_id', $video->id)->delete();

            $openJobs = $video->transcodes()
                ->whereIn('status', [TranscodeStatus::Queued, TranscodeStatus::Processing])
                ->pluck('id')
                ->all();

            $mediaDirectory = $video->mediaDirectory();
            $rawFile = $video->raw_file_path;

            $video->delete();

            // Dosyalar kayıt kesinleşince silinir: silme daha büyük bir transaction içindeyse (ör. hesap
            // silme) ve geri alınırsa video kayıtta kalır, dosyaları da yerinde olmalıdır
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
            if ($openJobs) {
                CancelTranscodingJobs::dispatch($openJobs, $mediaDirectory)->afterCommit();
                CancelTranscodingJobs::dispatch([], $mediaDirectory)->afterCommit()->delay(now()->addMinutes(2));
            }
        });
    }
}
