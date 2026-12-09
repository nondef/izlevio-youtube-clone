<?php

namespace App\Console\Commands;

use App\Models\Video;
use App\Support\Disks;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Tek seferlik geçiş: eskiden HLS çıktısı herkese açık medya diskine yazılıyordu; adresini bilen
 * herkes video gizlense ya da kaldırılsa da izleyebiliyordu. Bu komut mevcut videoların HLS
 * klasörlerini (hls/) herkese açık olmayan video diskine taşır, servisin ürettiği küçük resmi
 * medya diskinde kalıcı bir yere kopyalar ve medya diskindeki HLS kopyasını siler.
 *
 * Tekrar çalıştırmak güvenlidir: taşınmış videolar atlanır, yarıda kalan video baştan kopyalanır.
 */
class MoveHlsToPrivateStorage extends Command
{
    protected $signature = 'videos:move-hls-to-private-storage';

    protected $description = 'Mevcut videoların HLS dosyalarını herkese açık medya diskinden video diskine taşır';

    public function handle(): int
    {
        $moved = 0;
        $failed = 0;

        Video::query()->select(['id', 'channel_id', 'thumbnail'])->chunkById(100, function ($videos) use (&$moved, &$failed) {
            foreach ($videos as $video) {
                try {
                    if ($this->move($video)) {
                        $moved++;
                    }
                } catch (Throwable $e) {
                    $failed++;
                    report($e);
                    $this->components->error("{$video->id}: {$e->getMessage()}");
                }
            }
        });

        $this->components->info("Taşınan video: {$moved}, hata: {$failed}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function move(Video $video): bool
    {
        $media = Disks::media();
        $videos = Disks::videos();
        $directory = $video->mediaDirectory().'/hls';
        $files = $media->allFiles($directory);

        if ($files === []) {
            return false;
        }

        // Önce kopyalanır; medya diskindeki kopya ancak hepsi yerine ulaşınca silinir. Yerel diskler
        // hata fırlatmak yerine false döner (throw => false); her adım ayrıca denetlenir.
        foreach ($files as $file) {
            $stream = $media->readStream($file);

            if (! is_resource($stream)) {
                throw new RuntimeException("Okunamadı: {$file}");
            }

            try {
                $written = $videos->writeStream($file, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $written || $videos->size($file) !== $media->size($file)) {
                throw new RuntimeException("Video diskine yazılamadı: {$file}");
            }
        }

        // Servisin ürettiği küçük resim hls/ altındaydı; silinmeden önce kalıcı yerine kopyalanır
        // (ApplyTranscodingUpdate'in yeni videolarda kullandığı yer)
        if ($video->thumbnail && str_starts_with($video->thumbnail, $directory.'/') && $media->exists($video->thumbnail)) {
            $target = $video->mediaDirectory().'/thumbnails/generated-'.basename(dirname($video->thumbnail)).'.jpg';

            if (! $media->copy($video->thumbnail, $target) || ! $media->exists($target)) {
                throw new RuntimeException("Küçük resim kopyalanamadı: {$video->thumbnail}");
            }

            // updated_at ve model olayları değişmesin: kullanıcı açısından video değişmedi
            Video::whereKey($video->id)->toBase()->update(['thumbnail' => $target]);
        }

        $media->deleteDirectory($directory);

        return true;
    }
}
