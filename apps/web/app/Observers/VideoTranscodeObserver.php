<?php

namespace App\Observers;

use App\Enums\TranscodeStatus;
use App\Events\StudioVideoChanged;
use App\Models\VideoTranscode;

/**
 * İşleme durumu videonun değil denemenin satırında tutulduğu için stüdyonun canlı güncellemesi
 * (StudioVideoChanged) buradan yayınlanır. Alan adları arayüzün bildiği video alanlarıdır.
 */
class VideoTranscodeObserver
{
    private const array FIELDS = [
        'status' => 'transcode_status',
        'error' => 'transcode_error',
        'progress' => 'processing_percentage',
    ];

    /** Yeni deneme (yükleme bitti ya da yeniden denendi): durumun tamamı değişmiş sayılır */
    public function created(VideoTranscode $transcode): void
    {
        $this->broadcast($transcode, array_values(self::FIELDS));
    }

    public function updated(VideoTranscode $transcode): void
    {
        $this->broadcast($transcode, array_values(array_intersect_key(self::FIELDS, $transcode->getChanges())));
    }

    private function broadcast(VideoTranscode $transcode, array $changes): void
    {
        // İptal edilen deneme yerini yeni denemeye bırakır; yayını o yapar
        if (! $changes || $transcode->status === TranscodeStatus::Canceled) {
            return;
        }

        $video = $transcode->video;
        $video->setRelation('latestTranscode', $transcode);

        StudioVideoChanged::broadcastQuietly(new StudioVideoChanged($video, 'updated', $changes));
    }
}
