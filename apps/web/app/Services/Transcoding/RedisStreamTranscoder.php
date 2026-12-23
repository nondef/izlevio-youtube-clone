<?php

namespace App\Services\Transcoding;

use App\Contracts\VideoTranscoder;
use App\Exceptions\TranscoderUnavailableException;
use App\Models\Video;
use App\Support\Uploads\StoragePressure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * İşleri Redis Streams kuyruğuna yazar; services/transcoder/ klasöründeki Node.js servis(ler)i
 * bu kuyruktan okur. Servis sonuçları ayrı bir olay kuyruğuna yazar (bkz.
 * transcoder:listen). Yedek durum sorgusu servisin HTTP API'si üzerinden yapılır.
 */
class RedisStreamTranscoder implements VideoTranscoder
{
    /** Stream'de en fazla yaklaşık bu kadar kayıt tutulur (bekleyen işlerden çok daha fazlası) */
    private const MAX_STREAM_LENGTH = 10000;

    /** @var array<string, int>|null iş kuyruğundaki iş kimlikleri (bkz. inStream) */
    private ?array $streamJobIds = null;

    public function __construct(
        private readonly Connection $redis,
        private readonly string $stream,
        private readonly string $statusUrl,
        private readonly string $token,
    ) {}

    public function submit(Video $video, string $jobId): void
    {
        // executeRaw: Laravel'in Redis anahtar ön eki (REDIS_PREFIX) eklenmez;
        // Node.js servisi stream'i tam bu adla okur.
        $this->command([
            // MAXLEN ~: işlenmiş eski kayıtlar budanır, stream sınırsız büyümez
            'XADD', $this->stream, 'MAXLEN', '~', (string) self::MAX_STREAM_LENGTH, '*',
            'job_id', $jobId,
            'external_id', $video->id,
            // Servis ham videoyu "uploads" bucket'ından okur (RAW_VIDEO_DISK)
            'input', $video->raw_file_path,
            // ve HLS çıktısını "media" bucket'ında bu klasöre yazar (MEDIA_DISK)
            'output_dir', $video->hlsDirectory($jobId),
            // Servis kaynağı inceleyince sınırı aşanı dönüştürmeden reddeder (bkz. config/video.php)
            ...self::limits(),
        ]);
    }

    /** @return list<string> alan, değer, ... (tanımsız sınır gönderilmez: servis "sınır yok" sayar) */
    private static function limits(): array
    {
        $limits = [
            'max_duration' => config('video.max_duration_seconds'),
            'max_source_height' => config('video.max_source_height'),
            'max_rendition' => StoragePressure::maxRendition(),
        ];

        return collect($limits)
            ->filter(fn ($value) => $value > 0)
            ->flatMap(fn ($value, $field) => [$field, (string) $value])
            ->values()
            ->all();
    }

    public function status(string $jobId): array
    {
        try {
            $response = Http::baseUrl($this->statusUrl)
                ->withToken($this->token)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->get("/jobs/{$jobId}");
        } catch (ConnectionException $e) {
            throw new TranscoderUnavailableException('Dönüştürme servisine ulaşılamadı.', previous: $e);
        }

        // Servis işi tanımıyor: ya henüz hiçbir örnek almadı (kuyrukta bekliyor) ya da kuyruğa
        // hiç ulaşmadı / kuyruktan düştü ("lost"; bkz. videos:sync-transcoding)
        if ($response->notFound()) {
            return [
                'status' => $this->inStream($jobId) ? 'queued' : 'lost',
                'progress' => 0,
                'error' => null,
                'result' => null,
            ];
        }

        try {
            return $response->throw()->json();
        } catch (RequestException $e) {
            throw new TranscoderUnavailableException('İş durumu alınamadı: '.$e->getMessage(), previous: $e);
        }
    }

    public function cancel(string $jobId): void
    {
        try {
            $response = Http::baseUrl($this->statusUrl)
                ->withToken($this->token)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(10)
                ->delete("/jobs/{$jobId}");
        } catch (ConnectionException $e) {
            throw new TranscoderUnavailableException('Dönüştürme servisine ulaşılamadı.', previous: $e);
        }

        // 409: iş zaten bitmiş (tamamlandı / başarısız / iptal); durdurulacak bir şey yok
        if ($response->conflict()) {
            return;
        }

        try {
            $response->throw();
        } catch (RequestException $e) {
            throw new TranscoderUnavailableException('İş iptal edilemedi: '.$e->getMessage(), previous: $e);
        }
    }

    /** İş, servisin henüz almadığı kayıtlar dahil iş kuyruğunda (stream) duruyor mu? */
    private function inStream(string $jobId): bool
    {
        // Bir çalıştırmada (ör. senkronizasyon komutu) stream yalnızca bir kez okunur;
        // en fazla ~MAX_STREAM_LENGTH kayıt. Yanıt: [[kimlik, [alan, değer, ...]], ...]
        $this->streamJobIds ??= collect($this->command(['XRANGE', $this->stream, '-', '+']) ?: [])
            ->map(function (array $entry) {
                foreach (array_chunk($entry[1] ?? [], 2) as [$name, $value]) {
                    if ($name === 'job_id') {
                        return $value;
                    }
                }

                return null;
            })
            ->filter()
            ->flip()
            ->all();

        return isset($this->streamJobIds[$jobId]);
    }

    /**
     * Predis, Redis'in hata yanıtlarını (ör. bellek dolu, salt okunur kopya) fırlatmaz; metin
     * olarak döner ve $error'u işaretler. Bunlar yakalanmazsa iş kuyruğa yazılmamışken
     * yazılmış sanılır.
     */
    private function command(array $arguments): mixed
    {
        $error = false;

        try {
            $reply = $this->redis->client()->executeRaw($arguments, $error);
        } catch (Throwable $e) {
            throw new TranscoderUnavailableException('İş kuyruğuna (Redis) ulaşılamadı. Redis çalışıyor mu?', previous: $e);
        }

        if ($error) {
            throw new TranscoderUnavailableException("İş kuyruğu (Redis) {$arguments[0]} komutunu reddetti: {$reply}");
        }

        return $reply;
    }
}
