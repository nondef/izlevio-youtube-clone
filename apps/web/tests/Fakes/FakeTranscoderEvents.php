<?php

namespace Tests\Fakes;

use App\Contracts\TranscoderEvents;

/**
 * Testlerde Redis'teki olay kuyruğunun yerine geçer. Redis Streams tüketici grubu gibi
 * davranır: okunan olay onaylanana kadar "bekliyor" sayılır ve yeniden alınabilir.
 */
class FakeTranscoderEvents implements TranscoderEvents
{
    /** @var array<string, array<string, string>> henüz okunmamış olaylar */
    private array $new = [];

    /** @var array<string, array<string, string>> okunmuş ama onaylanmamış olaylar */
    public array $pending = [];

    /** @var string[] onaylanan olay kimlikleri */
    public array $acked = [];

    private int $sequence = 0;

    /** Servisin yaptığı gibi kuyruğa olay ekler */
    public function add(string $event, string $jobId, string $externalId, array $payload = []): string
    {
        $id = '1-'.(++$this->sequence);

        $this->new[$id] = [
            'event' => $event,
            'job_id' => $jobId,
            'external_id' => $externalId,
            'payload' => json_encode(['job_id' => $jobId, 'external_id' => $externalId, ...$payload]),
        ];

        return $id;
    }

    /** Ham alanlarla olay ekler (bozuk olay testleri için) */
    public function addRaw(array $fields): string
    {
        $id = '1-'.(++$this->sequence);
        $this->new[$id] = $fields;

        return $id;
    }

    public function ensureGroup(): void {}

    public function read(string $consumer, int $count, int $blockMs): array
    {
        $batch = array_slice($this->new, 0, $count, preserve_keys: true);
        $this->new = array_diff_key($this->new, $batch);
        $this->pending += $batch;

        return $batch;
    }

    public function claimStale(string $consumer, int $minIdleMs, int $count): array
    {
        return array_slice($this->pending, 0, $count, preserve_keys: true);
    }

    public function ack(array $ids): void
    {
        foreach ($ids as $id) {
            unset($this->pending[$id]);
            $this->acked[] = $id;
        }
    }
}
