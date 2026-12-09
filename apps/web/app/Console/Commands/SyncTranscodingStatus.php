<?php

namespace App\Console\Commands;

use App\Actions\Transcoding\ApplyTranscodingUpdate;
use App\Contracts\VideoTranscoder;
use App\Enums\TranscodeStatus;
use App\Exceptions\TranscoderUnavailableException;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Channel;
use App\Models\VideoTranscode;
use Illuminate\Console\Command;

/**
 * Olay dinleyicisi (transcoder:listen) durumu normalde anında günceller. Dinleyici uzun süre
 * kapalı kaldıysa ve olaylar kuyruktan budandıysa, bu komut süren işlerin durumunu servisten sorgulayıp eşitler.
 */
class SyncTranscodingStatus extends Command
{
    protected $signature = 'videos:sync-transcoding';

    protected $description = 'İşlenmekte olan videoların durumunu dönüştürme servisinden günceller';

    /** Bu süreden yeni denemeler kayıp sayılmaz (bkz. resubmitLost) */
    private const LOST_GRACE_MINUTES = 2;

    public function handle(VideoTranscoder $transcoder, ApplyTranscodingUpdate $apply): int
    {
        $this->submitWaitingChannels();

        $transcodes = VideoTranscode::query()
            ->whereIn('status', [TranscodeStatus::Queued, TranscodeStatus::Processing])
            ->with('video')
            ->get();

        if ($transcodes->isEmpty()) {
            $this->components->info('Senkronize edilecek video yok.');

            return self::SUCCESS;
        }

        foreach ($transcodes as $transcode) {
            try {
                $job = $transcoder->status($transcode->id);
            } catch (TranscoderUnavailableException $e) {
                $this->components->error($e->getMessage());

                return self::FAILURE;
            }

            // Kuyruğa hiç ulaşmamış ya da kuyruktan düşmüş iş: sıraya geri alınıp yeniden gönderilir.
            // Yoksa deneme süresiz "sırada" kalır ve kanalın kuyruktaki yerini kapatır.
            if ($job['status'] === 'lost') {
                $this->resubmitLost($transcode);

                continue;
            }

            $apply($transcode->video, $transcode->id, $job['status'], (int) $job['progress'], $job['result'] ?? null, $job['error'] ?? null);

            $this->components->twoColumnDetail($transcode->video->title, $transcode->fresh()->status->value);
        }

        return self::SUCCESS;
    }

    /**
     * Sırada bekleyen videosu olan kanallar için gönderimi yeniden tetikler. Normalde kanalın bir
     * videosu bitince sıradaki kendiliğinden gönderilir; bu, o an kuyruğa ulaşılamadıysa ya da
     * video toplu silindiyse (model olayı olmadan) sıranın takılı kalmaması içindir.
     * Kanalın sınırı doluysa iş bir şey yapmaz.
     */
    private function submitWaitingChannels(): void
    {
        Channel::query()
            ->whereHas('transcodes', fn ($query) => $query
                ->where('status', TranscodeStatus::Pending)
                ->whereNotNull('videos.raw_file_path'))
            ->pluck('id')
            ->each(fn (string $channelId) => SubmitVideoForTranscoding::dispatch($channelId));
    }

    /**
     * Kayıp denemeyi "pending"e alır ve kanalın sırasını yürütür. Yeni gönderilen bir iş, durumu
     * kuyruğa yazmadan önce kaydedildiği için kısa bir süre kayıp görünebilir; o süre beklenir.
     */
    private function resubmitLost(VideoTranscode $transcode): void
    {
        if ($transcode->updated_at->gt(now()->subMinutes(self::LOST_GRACE_MINUTES))) {
            return;
        }

        $transcode->update(['status' => TranscodeStatus::Pending]);
        SubmitVideoForTranscoding::dispatch($transcode->video->channel_id);

        $this->components->twoColumnDetail($transcode->video->title, 'kuyrukta yoktu, yeniden gönderildi');
    }
}
