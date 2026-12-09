<?php

namespace App\Actions\Transcoding;

use App\Models\Video;
use Illuminate\Support\Facades\Log;

/**
 * Dönüştürme servisinin olay kuyruğundan gelen bir olayı videoya uygular
 * (bkz. php artisan transcoder:listen).
 */
class HandleTranscoderEvent
{
    private const EVENT_STATUS = [
        'job.started' => 'processing',
        'job.progress' => 'processing',
        // Bir kalite hazır (iş sürüyor): sonuç, o ana kadar hazır olan kalitelerin oynatma listesini içerir
        'job.rendition_ready' => 'processing',
        'job.completed' => 'completed',
        'job.failed' => 'failed',
        'job.canceled' => 'canceled',
    ];

    public function __construct(private readonly ApplyTranscodingUpdate $apply) {}

    /**
     * @param  array<string, string>  $fields  ['event', 'job_id', 'external_id', 'payload' => json]
     */
    public function __invoke(array $fields): void
    {
        $status = self::EVENT_STATUS[$fields['event'] ?? ''] ?? null;
        $payload = json_decode($fields['payload'] ?? '', true);

        if (! $status || empty($fields['job_id']) || empty($fields['external_id']) || ! is_array($payload)) {
            Log::warning('Anlaşılamayan dönüştürme olayı atlandı', ['fields' => $fields]);

            return;
        }

        if (in_array($fields['event'], ['job.completed', 'job.rendition_ready'], true) && empty($payload['result']['playlist'])) {
            Log::warning('Oynatma listesi olmayan "bitti" olayı atlandı', ['fields' => $fields]);

            return;
        }

        // Silinmiş bir videonun olayı: yapılacak bir şey yok
        $video = Video::find($fields['external_id']);

        if (! $video) {
            return;
        }

        ($this->apply)(
            $video,
            $fields['job_id'],
            $status,
            (int) ($payload['progress'] ?? 0),
            is_array($payload['result'] ?? null) ? $payload['result'] : null,
            $payload['error'] ?? null,
        );
    }
}
