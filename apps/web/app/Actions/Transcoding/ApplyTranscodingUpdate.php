<?php

namespace App\Actions\Transcoding;

use App\Enums\TranscodeStatus;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Video;
use App\Models\VideoTranscode;
use App\Support\Disks;
use Illuminate\Support\Facades\DB;

/**
 * Dönüştürme servisinden gelen durumu dönüştürme denemesine (iş kimliği = video_transcodes.id)
 * ve hazır olan çıktıyı videoya uygular.
 * Hem olay dinleyicisi (transcoder:listen) hem de senkronizasyon komutu bunu kullanır.
 */
class ApplyTranscodingUpdate
{
    /**
     * @param  string  $status  Servisteki durum: queued | processing | completed | failed | canceled
     * @param  array|null  $result  İşleme sürerken de gelebilir: ilk kaliteler hazırsa oynatma listesini içerir
     */
    public function __invoke(Video $video, string $jobId, string $status, int $progress = 0, ?array $result = null, ?string $error = null): void
    {
        // Olay dinleyicisi (transcoder:listen) ve senkronizasyon komutu aynı denemeyi aynı anda
        // güncelleyebilir. Satır kilitlenir ve durum kilidin içinde okunur: önce "bitti" yazıldıysa,
        // servisten daha önce okunmuş bayat bir "işleniyor" onu geri almaz.
        $transcode = DB::transaction(function () use ($video, $jobId, $status, $progress, $result, $error) {
            $transcode = VideoTranscode::lockForUpdate()->find($jobId);

            // Bilinmeyen, başka videoya ait ya da sonuçlanmış (yeniden denemeyle iptal edilmiş dahil)
            // denemeden gelen geç bildirimler yok sayılır
            if (! $transcode || $transcode->video_id !== $video->id || $transcode->status->isFinal()) {
                return null;
            }

            // Çağıran videoyu kilitten önce yüklemiş olabilir (ör. senkronizasyon komutu)
            $video->refresh();

            match ($status) {
                // Servisten önceden okunmuş bayat bir "sırada", başlamış denemeyi geri almaz
                'queued' => $transcode->status === TranscodeStatus::Pending
                    ? $transcode->update(['status' => TranscodeStatus::Queued])
                    : null,
                'processing' => $this->progress($video, $transcode, $progress, $result),
                'completed' => $this->complete($video, $transcode, $result ?? []),
                'failed' => $this->fail($transcode, $error ?: 'Video işlenemedi.'),
                'canceled' => $this->fail($transcode, 'İşlem iptal edildi.'),
                default => null,
            };

            return $transcode;
        });

        // Kanalın kuyruktaki yeri boşaldı: sırada bekleyen videosu varsa gönderilir
        if ($transcode?->status->isFinal()) {
            SubmitVideoForTranscoding::dispatch($video->channel_id);
        }
    }

    private function progress(Video $video, VideoTranscode $transcode, int $progress, ?array $result): void
    {
        $transcode->update([
            'status' => TranscodeStatus::Processing,
            // Sıra dışı gelen bildirimler yüzdeyi geri düşürmesin; %100 yalnızca bitince
            'progress' => max($transcode->progress, min($progress, 99)),
        ]);

        // İlk kalite(ler) hazır: video izlenebilir, kalan kaliteler oynatma listesine eklendikçe görünür
        if (! empty($result['playlist']) && $this->isOwnOutput($video, $result)) {
            $video->update($this->playable($video, $result));
        }
    }

    /**
     * Olaylar Redis'ten gelir; servisin bildirdiği yollar videonun kendi HLS klasöründe olmalı
     * (Video::hlsDirectory ya da eski biçimde doğrudan hls/ altı). Başka videoya ya da depolamanın
     * başka bir yerine işaret eden yol uygulanmaz.
     */
    private function isOwnOutput(Video $video, array $result): bool
    {
        $root = $video->mediaDirectory().'/hls/';

        foreach (['playlist', 'thumbnail'] as $key) {
            $path = $result[$key] ?? null;

            if ($key === 'thumbnail' && $path === null) {
                continue;
            }

            if (! is_string($path) || ! str_starts_with($path, $root) || in_array('..', explode('/', $path), true)) {
                report(new \UnexpectedValueException("Dönüştürme servisi videonun klasörü dışında bir {$key} bildirdi: ".json_encode($path)));

                return false;
            }
        }

        return true;
    }

    /** Oynatma listesi hazır olan videonun oynatılabilmesi için gereken alanlar */
    private function playable(Video $video, array $result): array
    {
        return [
            'processed_file_path' => $result['playlist'],
            'playable_at' => $video->playable_at ?? now(),
            'duration' => $result['duration'] ?? $video->duration,
            // Ara sonuçta o ana kadar üretilenler; tamamlanınca bütün çıktı
            'storage_bytes' => isset($result['storage_bytes']) ? (int) $result['storage_bytes'] : $video->storage_bytes,
            'thumbnail' => $this->thumbnail($video, $result['thumbnail'] ?? null),
        ];
    }

    /**
     * Servisin ürettiği küçük resim HLS çıktısıyla birlikte herkese açık olmayan video diskindedir;
     * listelerde gösterilebilmesi için medya diskine kopyalanır (thumbnails/generated-<iş>.jpg).
     *
     * Kullanıcı kendi küçük resmini yüklediyse üzerine yazılmaz. Önceki bir dönüştürme denemesinin
     * ürettiği küçük resim ise bu işinkiyle değiştirilir.
     */
    private function thumbnail(Video $video, ?string $generated): ?string
    {
        $current = $video->thumbnail;

        if (! $generated || ($current && ! $this->isGeneratedThumbnail($video, $current))) {
            return $current;
        }

        $target = $video->mediaDirectory().'/thumbnails/generated-'.basename(dirname($generated)).'.jpg';

        if ($current === $target) {
            return $current;
        }

        // Kopyalanamazsa (depolama o an kapalı) eskisi kalır; sonraki olayda yeniden denenir
        $copied = rescue(function () use ($generated, $target) {
            $stream = Disks::videos()->readStream($generated);

            if (! is_resource($stream)) {
                return false;
            }

            try {
                return Disks::media()->writeStream($target, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, false);

        if (! $copied) {
            return $current;
        }

        // Önceki denemenin kopyası artık kullanılmıyor
        if ($current && $current !== $target) {
            DB::afterCommit(fn () => Disks::deleteQuietly(Disks::media(), $current));
        }

        return $target;
    }

    /** Servisin ürettiği (kullanıcının yüklemediği) küçük resim mi? Eski biçimde hls/ altındadır. */
    private function isGeneratedThumbnail(Video $video, string $thumbnail): bool
    {
        return str_starts_with($thumbnail, $video->mediaDirectory().'/hls/')
            || str_starts_with($thumbnail, $video->mediaDirectory().'/thumbnails/generated-');
    }

    private function complete(Video $video, VideoTranscode $transcode, array $result): void
    {
        // Oynatma listesi yoksa ya da geçersizse video "hazır" yapılmaz; deneme başarısız sayılır ve
        // yeniden denenebilir (yoksa playable() eksik anahtarla hata verir ve olay her seferinde takılırdı)
        if (empty($result['playlist']) || ! $this->isOwnOutput($video, $result)) {
            $this->fail($transcode, 'Dönüştürme servisi geçerli bir çıktı bildirmedi.');

            return;
        }

        $rawFile = $video->raw_file_path;

        // İkisi birlikte (__invoke'un transaction'ında): video güncellenemezse deneme "hazır" kalmaz
        // ve olay yeniden teslim edildiğinde işlenebilir (yoksa "zaten bitmiş" diye yok sayılırdı)
        $transcode->update([
            'status' => TranscodeStatus::Ready,
            'progress' => 100,
        ]);

        $video->update([
            ...$this->playable($video, $result),
            'raw_file_path' => null,
        ]);

        // Dosyalar kayıt kesinleşince silinir: işlem geri alınırsa ham dosya yeniden denemede gerekir.
        // Ham dosyaya artık gerek yok; HLS çıktısı oynatılır
        DB::afterCommit(function () use ($video, $transcode, $result, $rawFile) {
            if ($rawFile) {
                Disks::deleteQuietly(Disks::rawVideos(), $rawFile);
            }

            $this->deleteOtherOutputs($video, $transcode->id, $result['playlist'] ?? '');
        });
    }

    /**
     * Her dönüştürme kendi klasörüne yazar (Video::hlsDirectory). Önceki denemelerden kalan
     * klasörler artık kullanılmaz; yalnızca bu işin çıktısı kalır.
     */
    private function deleteOtherOutputs(Video $video, string $jobId, string $playlist): void
    {
        $current = $video->hlsDirectory($jobId);

        // Sürümlü klasörlerden önce gönderilmiş bir iş çıktısını doğrudan hls/ altına yazmış olabilir;
        // o durumda kalite klasörleri (hls/720p...) oynatılan çıktının kendisidir, silinmez
        if (! str_starts_with($playlist, $current.'/')) {
            return;
        }

        rescue(function () use ($video, $current) {
            foreach (Disks::videos()->directories($video->mediaDirectory().'/hls') as $directory) {
                if ($directory !== $current) {
                    Disks::deleteDirectoryQuietly(Disks::videos(), $directory);
                }
            }
        });
    }

    private function fail(VideoTranscode $transcode, string $error): void
    {
        $transcode->update([
            'status' => TranscodeStatus::Failed,
            'error' => mb_substr($error, 0, 1000),
        ]);
    }
}
