<?php

namespace App\Jobs;

use App\Contracts\VideoTranscoder;
use App\Support\Disks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Laravel'de bırakılan dönüştürme denemelerini (video silindi ya da yeniden denendi) serviste de
 * durdurur. Yoksa servis işi sonuna kadar işler: worker boşuna meşgul olur, kanalın kuyruktaki
 * sınırı aşılır ve silinmiş videonun çıktısı depolamaya yeniden yazılır.
 *
 * Servise o an ulaşılamazsa iş kuyrukta yeniden denenir.
 *
 * $cleanupDirectory verilirse (silinen video) iptalden sonra videonun medya klasörü yeniden
 * silinir: iptal ulaşmadan yazılmış dosyalar kalmasın.
 */
class CancelTranscodingJobs implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @param  list<string>  $jobIds  servisteki iş kimlikleri (video_transcodes.id) */
    public function __construct(
        public array $jobIds,
        public ?string $cleanupDirectory = null,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    public function handle(VideoTranscoder $transcoder): void
    {
        foreach ($this->jobIds as $jobId) {
            // Bitmiş ya da tanınmayan iş sessizce geçer; tekrar çalıştırmak güvenlidir
            $transcoder->cancel($jobId);
        }

        // Servis çıktısını video diskine yazar
        if ($this->cleanupDirectory) {
            Disks::deleteDirectoryQuietly(Disks::videos(), $this->cleanupDirectory);
        }
    }
}
