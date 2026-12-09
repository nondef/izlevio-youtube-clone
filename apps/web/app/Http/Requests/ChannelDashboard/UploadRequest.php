<?php

namespace App\Http\Requests\ChannelDashboard;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Parça parça yüklemenin başlangıcı: dosyanın kendisi değil adı ve boyutu doğrulanır.
 * İçeriğin gerçekten MP4 olup olmadığı son parça geldiğinde kontrol edilir.
 */
class UploadRequest extends FormRequest
{
    /** Tek parçanın hedef boyutu; PHP sınırı daha küçükse ona uyulur */
    private const PREFERRED_CHUNK_BYTES = 5 * 1024 * 1024;

    /**
     * Yetki kontrolü rotadaki "can:manage,channel" middleware'inde yapılıyor.
     */
    public function authorize(): bool
    {
        return true;
    }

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

    public function rules(): array
    {
        return [
            'file_name' => ['required', 'string', 'max:255', 'regex:/\.mp4$/i'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(self::maxSizeMb() * 1024 * 1024)],
            'videoTitle' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'file_name.required' => 'Lütfen bir video dosyası seçin.',
            'file_name.regex' => 'Yalnızca .mp4 uzantılı dosyalar yüklenebilir.',
            'size.max' => 'Video en fazla '.self::maxSizeMb().' MB olabilir.',
        ];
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
