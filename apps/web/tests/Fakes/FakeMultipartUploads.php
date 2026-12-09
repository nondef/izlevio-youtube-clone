<?php

namespace Tests\Fakes;

use App\Contracts\MultipartUploads;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Testlerde nesne depolamanın yerine geçer. Tamamlanan dosyalar verilen diske
 * (sahte "uploads" diski) yazılır; tarayıcının imzalı adrese yaptığı yükleme put() ile
 * taklit edilir.
 */
class FakeMultipartUploads implements MultipartUploads
{
    /** @var array<string, array{key: string, parts: array<int, string>}> */
    public array $uploads = [];

    /** @var string[] iptal edilen yükleme kimlikleri */
    public array $aborted = [];

    /** true: depolama servisi kapalıymış gibi davranır */
    public bool $unavailable = false;

    public function __construct(private readonly Filesystem $disk) {}

    public function create(string $key, string $contentType): string
    {
        if ($this->unavailable) {
            throw new RuntimeException('Connection refused');
        }

        $uploadId = 'mpu-'.Str::random(12);
        $this->uploads[$uploadId] = ['key' => $key, 'parts' => []];

        return $uploadId;
    }

    public function partUrl(string $key, string $uploadId, int $partNumber, DateTimeInterface $expiresAt): string
    {
        return "https://storage.test/uploads/{$key}?uploadId={$uploadId}&partNumber={$partNumber}";
    }

    /** Tarayıcının imzalı adrese bir parça göndermesi */
    public function put(string $uploadId, int $partNumber, string $content): void
    {
        $this->uploads[$uploadId]['parts'][$partNumber] = $content;
    }

    public function parts(string $key, string $uploadId): array
    {
        // Gerçek depolama gibi: birleştirilmiş ya da iptal edilmiş yükleme artık yoktur
        if (! isset($this->uploads[$uploadId])) {
            throw new RuntimeException('NoSuchUpload');
        }

        $parts = array_map('strlen', $this->uploads[$uploadId]['parts']);
        ksort($parts);

        return $parts;
    }

    public function complete(string $key, string $uploadId): void
    {
        $parts = $this->uploads[$uploadId]['parts'];
        ksort($parts);

        $this->disk->put($key, implode('', $parts));
        unset($this->uploads[$uploadId]);
    }

    public function abort(string $key, string $uploadId): void
    {
        unset($this->uploads[$uploadId]);
        $this->aborted[] = $uploadId;
    }

    public function head(string $key, int $bytes): string
    {
        return substr((string) $this->disk->get($key), 0, $bytes);
    }

}
