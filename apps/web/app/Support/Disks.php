<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

/**
 * Uygulama dosyalarının durduğu diskler (bkz. config/filesystems.php).
 */
final class Disks
{
    /** Herkese açık dosyalar: küçük resimler, kanal fotoğrafları */
    public static function media(): Filesystem
    {
        return Storage::disk(config('filesystems.media_disk'));
    }

    /**
     * Dönüştürülmüş (HLS) videolar. Herkese açık değildir: dosyalar yalnızca görme izni denetlenerek
     * Laravel üzerinden verilir (VideoMediaController).
     */
    public static function videos(): Filesystem
    {
        return Storage::disk(config('filesystems.videos_disk'));
    }

    /**
     * Video dosyasının tarayıcıya verilecek kısa ömürlü imzalı adresi. Nesne depolama yoksa (yerel
     * disk) null döner; dosya o zaman Laravel'den akıtılır. Depolamaya tarayıcı farklı bir adresten
     * ulaşıyorsa (Docker içinde "storage:8333") adres public_endpoint ile imzalanır: imza adresteki
     * sunucu adını da kapsadığı için sonradan değiştirilemez.
     */
    public static function temporaryVideoUrl(string $path, DateTimeInterface $expiresAt): ?string
    {
        $disk = self::videos();

        if (! $disk instanceof AwsS3V3Adapter) {
            return null;
        }

        $config = $disk->getConfig();

        if (! empty($config['public_endpoint'])) {
            $disk = Storage::build(['endpoint' => $config['public_endpoint']] + $config);
        }

        return $disk->temporaryUrl($path, $expiresAt);
    }

    /** Dönüştürülmeyi bekleyen ham videolar */
    public static function rawVideos(): Filesystem
    {
        return Storage::disk(config('filesystems.raw_video_disk'));
    }

    /**
     * Ham videolar yerel diskte mi? Öyleyse yüklenen dosya doğrudan orada kalır,
     * nesne depolamaya aktarılmaz.
     */
    public static function rawVideosAreLocal(): bool
    {
        return config('filesystems.raw_video_disk') === 'local';
    }

    /**
     * Dosya silme en iyi çaba ile yapılır: depolama servisi o an kapalıysa kayıt
     * silme gibi asıl işlem yarıda kalmasın, hata loglansın.
     */
    public static function deleteQuietly(Filesystem $disk, string ...$paths): void
    {
        rescue(fn () => $disk->delete($paths));
    }

    public static function deleteDirectoryQuietly(Filesystem $disk, string $directory): void
    {
        rescue(fn () => $disk->deleteDirectory($directory));
    }
}
