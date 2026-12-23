<?php

namespace App\Support;

/** Video yüklemesinin boyut sınırları ve parça boyutları */
final class UploadSizes
{
    /** Tek parçanın hedef boyutu; PHP sınırı daha küçükse ona uyulur */
    private const PREFERRED_CHUNK_BYTES = 5 * 1024 * 1024;

    /** Uygulamanın kabul ettiği en büyük video boyutu (MB), config/video.php */
    public static function maxSizeMb(): int
    {
        return max(1, (int) config('video.max_upload_mb'));
    }

    /**
     * direct: depolamaya doğrudan giden parçanın boyutu. S3 parçaları en az 5 MB olmalı
     * (sonuncusu hariç) ve bir yükleme en fazla 10.000 parça olabilir.
     */
    public static function partSizeBytes(int $fileSize): int
    {
        $preferred = 8 * 1024 * 1024;
        $mb = 1024 * 1024;

        return max($preferred, (int) ceil($fileSize / 10_000 / $mb) * $mb);
    }

    /**
     * proxy: Laravel'e gelen her parçanın en büyük boyutu (bayt). Parçalar post_max_size'ın
     * altında kaldığı için PHP'nin yükleme sınırı ne olursa olsun büyük videolar yüklenebilir.
     */
    public static function chunkSizeBytes(): int
    {
        $postMax = self::iniBytes('post_max_size');

        if ($postMax <= 0) {
            return self::PREFERRED_CHUNK_BYTES;
        }

        // İstek başlıkları için pay bırakılır
        return max(256 * 1024, min(self::PREFERRED_CHUNK_BYTES, $postMax - 64 * 1024));
    }

    /** php.ini değerini ("2M", "1G", "512K") bayta çevirir */
    private static function iniBytes(string $key): int
    {
        $value = trim((string) ini_get($key));
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
