<?php

namespace App\Support\Uploads;

use App\Models\Video;
use App\Models\VideoUpload;
use Illuminate\Support\Facades\Cache;

/**
 * Depolamanın ne kadar dolu olduğu ve buna göre yüklemelere uygulanan kısıtlar (bkz. config/video.php
 * storage). video.storage.capacity_gb tanımlı değilse doluluk bilinmez ve hiçbir kısıt uygulanmaz.
 *
 * Doluluk veritabanından tahmin edilir; nesne depolamanın (S3, SeaweedFS) boş alanı sorulamaz.
 * Ölçüm birkaç dakika önbellekte tutulur; storage:usage komutu düzenli olarak yeniler.
 */
final class StoragePressure
{
    public const NORMAL = 'normal';

    public const WARN = 'warn';

    public const RESTRICT = 'restrict';

    public const CLOSED = 'closed';

    private const CACHE_KEY = 'storage-pressure:used-bytes';

    public static function capacityBytes(): ?int
    {
        $gb = config('video.storage.capacity_gb');

        return $gb ? (int) ($gb * 1024 ** 3) : null;
    }

    /** Kullanılan alan (bayt): videoların HLS çıktısı ve süren yüklemelerin (tamamlanınca kaplayacağı) boyutu */
    public static function usedBytes(bool $fresh = false): int
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, now()->addMinutes(5), fn () => (int) Video::sum('storage_bytes') + (int) VideoUpload::sum('size'));
    }

    /** Doluluk oranı (0-1); kapasite tanımlı değilse null */
    public static function ratio(bool $fresh = false): ?float
    {
        $capacity = self::capacityBytes();

        return $capacity ? self::usedBytes($fresh) / $capacity : null;
    }

    public static function level(?float $ratio = null): string
    {
        $ratio ??= self::ratio();

        return match (true) {
            $ratio === null => self::NORMAL,
            $ratio >= config('video.storage.close_at') => self::CLOSED,
            $ratio >= config('video.storage.restrict_at') => self::RESTRICT,
            $ratio >= config('video.storage.warn_at') => self::WARN,
            default => self::NORMAL,
        };
    }

    public static function isClosed(): bool
    {
        return self::level() === self::CLOSED;
    }

    public static function isRestricted(): bool
    {
        return in_array(self::level(), [self::RESTRICT, self::CLOSED], true);
    }

    /** Dosya ve dönüştürme sırasında gereken ek alan için yer var mı? */
    public static function hasRoomFor(int $bytes): bool
    {
        $capacity = self::capacityBytes();

        return $capacity === null
            || $capacity - self::usedBytes() >= $bytes * config('video.storage.admission_factor');
    }

    /** Dönüştürme servisine gönderilecek en yüksek kalite; null: sınır yok */
    public static function maxRendition(): ?int
    {
        return self::isRestricted() ? (int) config('video.storage.restricted_max_rendition') : null;
    }

    /** Bu süredir ilerlemeyen yükleme oturumu bırakılmış sayılır ve silinir (bkz. VideoUpload::prunable) */
    public static function staleUploadHours(): int
    {
        return self::level() === self::NORMAL ? 24 : 6;
    }
}
