<?php

namespace App\Services\Transcoding;

use App\Contracts\TranscoderEvents;
use Illuminate\Redis\Connections\Connection;
use RuntimeException;

/**
 * Olay kuyruğu, Redis Streams tüketici grubuyla okunur: birden fazla Laravel sunucusu
 * dinlerken her olay yalnızca birine verilir; onaylanmayan olay kaybolmaz.
 *
 * executeRaw kullanılır: Laravel'in Redis anahtar ön eki (REDIS_PREFIX) eklenmez;
 * servis stream'e tam bu adla yazar.
 */
class RedisTranscoderEvents implements TranscoderEvents
{
    public function __construct(
        private readonly Connection $redis,
        private readonly string $stream,
        private readonly string $group,
    ) {}

    public function ensureGroup(): void
    {
        // "0": grup ilk kez kuruluyorsa stream'de bekleyen eski olaylar da işlenir
        // BUSYGROUP: grup zaten var
        $this->command(['XGROUP', 'CREATE', $this->stream, $this->group, '0', 'MKSTREAM'], allowError: 'BUSYGROUP');
    }

    public function read(string $consumer, int $count, int $blockMs): array
    {
        $response = $this->command([
            'XREADGROUP', 'GROUP', $this->group, $consumer,
            'COUNT', (string) $count,
            // Redis'te "BLOCK 0" sonsuza kadar bekler; beklenmeyecekse hiç gönderilmez
            ...($blockMs > 0 ? ['BLOCK', (string) $blockMs] : []),
            'STREAMS', $this->stream, '>',
        ]);

        // Yanıt: [[stream, [[kimlik, [alan, değer, ...]], ...]]] ya da zaman aşımında null
        return $this->entries($response[0][1] ?? []);
    }

    public function claimStale(string $consumer, int $minIdleMs, int $count): array
    {
        $response = $this->command([
            'XAUTOCLAIM', $this->stream, $this->group, $consumer, (string) $minIdleMs, '0', 'COUNT', (string) $count,
        ]);

        // Yanıt: [sonraki kimlik, [[kimlik, [alan, değer, ...]], ...], silinmiş kimlikler]
        return $this->entries($response[1] ?? []);
    }

    public function ack(array $ids): void
    {
        if ($ids) {
            $this->command(['XACK', $this->stream, $this->group, ...$ids]);
        }
    }

    /** @return array<string, array<string, string>> */
    private function entries(array $raw): array
    {
        $entries = [];

        foreach ($raw as [$id, $flat]) {
            // Silinmiş (budanmış) bir olay alanları olmadan gelebilir
            $fields = [];
            foreach (array_chunk($flat ?? [], 2) as [$name, $value]) {
                $fields[$name] = $value;
            }

            $entries[$id] = $fields;
        }

        return $entries;
    }

    private function command(array $arguments, ?string $allowError = null): mixed
    {
        $error = false;
        $response = $this->redis->client()->executeRaw($arguments, $error);

        if ($error && ! ($allowError && str_starts_with((string) $response, $allowError))) {
            throw new RuntimeException("Redis {$arguments[0]} başarısız: {$response}");
        }

        return $error ? null : $response;
    }
}
