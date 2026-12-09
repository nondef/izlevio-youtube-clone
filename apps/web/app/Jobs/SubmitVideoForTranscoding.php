<?php

namespace App\Jobs;

use App\Contracts\VideoTranscoder;
use App\Enums\TranscodeStatus;
use App\Exceptions\TranscoderUnavailableException;
use App\Models\Channel;
use App\Models\VideoTranscode;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kanalın sırada bekleyen (pending) dönüştürmelerini dönüştürme kuyruğuna (Redis Streams) yazar;
 * asıl işi Node.js servisi yapar. Ham video bu noktada zaten depolamadadır.
 *
 * Her gönderim bir video_transcodes satırıdır ve satırın id'si servisteki iş kimliğidir;
 * yeniden deneme yeni bir satır açar, eski denemeler geçmiş olarak kalır.
 *
 * Adil sıra: bir kanalın kuyrukta (queued + processing) aynı anda en fazla
 * services.transcoder.per_channel_limit dönüştürmesi olur. Fazlası "pending" bekler ve
 * kanalın bir dönüştürmesi bitince (ApplyTranscodingUpdate) sırayla gönderilir. Servisin kuyruğu
 * geliş sırasıyla işlediği için, çok video yükleyen bir kanal diğer kanalları bekletmez.
 *
 * Laravel'in kuyruğunda (queue:work) çalışır: isteği karşılayan PHP süreci beklemez ve
 * Laravel birden fazla sunucudayken iş, çalışanlardan birine düşer.
 */
class SubmitVideoForTranscoding implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $channelId) {}

    /**
     * @param VideoTranscoder $transcoder
     * @return void
     * @throws LockTimeoutException
     */
    public function handle(VideoTranscoder $transcoder): void
    {
        // Kanal bu arada silindiyse gönderilecek bir şey kalmamıştır
        $channel = Channel::find($this->channelId);

        if (! $channel) {
            return;
        }

        // Aynı kanal için aynı anda çalışan iki iş (ör. iki yükleme aynı anda bitti)
        // boş yer sayısını birlikte hesaplayıp sınırı aşmasın
        Cache::lock("transcode:channel:{$channel->id}", 30)
            ->block(10, fn () => $this->submitPending($transcoder, $channel));
    }

    private function submitPending(VideoTranscoder $transcoder, Channel $channel): void
    {
        $inFlight = $channel->transcodes()
            ->whereIn('status', [TranscodeStatus::Queued, TranscodeStatus::Processing])
            ->count();

        $free = max(0, (int) config('services.transcoder.per_channel_limit', 1) - $inFlight);

        if ($free === 0) {
            return;
        }

        // En eski bekleyen önce gönderilir
        $transcodes = $channel->transcodes()
            ->where('status', TranscodeStatus::Pending)
            ->whereNotNull('videos.raw_file_path')
            ->with('video')
            ->orderBy('video_transcodes.created_at')
            ->orderBy('video_transcodes.id')
            ->limit($free)
            ->get();

        foreach ($transcodes as $transcode) {
            if (! $this->submit($transcoder, $transcode)) {
                // Kuyruğa ulaşılamıyor; bu ve diğerleri "pending" kalır, videos:sync-transcoding yeniden dener
                return;
            }
        }
    }

    private function submit(VideoTranscoder $transcoder, VideoTranscode $transcode): bool
    {
        // Durum kuyruğa yazmadan ÖNCE kaydedilir: servis işi hemen alıp "başladı"
        // bildirimi gönderse bile Laravel o işi tanır.
        $transcode->update(['status' => TranscodeStatus::Queued]);

        try {
            $transcoder->submit($transcode->video, $transcode->id);
        } catch (TranscoderUnavailableException $e) {
            Log::warning('Video dönüştürme kuyruğuna yazılamadı; sırada bekleyecek', ['transcode' => $transcode->id, 'error' => $e->getMessage()]);

            // Kuyruğa ulaşamamak (Redis yeniden başlıyor, ağ kesintisi) videonun hatası değildir:
            // deneme sıraya geri döner ve videos:sync-transcoding kuyruk geri gelince gönderir.
            // "Başarısız" yapılsaydı kullanıcı her videoyu elle yeniden denemek zorunda kalırdı.
            $transcode->update(['status' => TranscodeStatus::Pending]);

            return false;
        }

        return true;
    }
}
