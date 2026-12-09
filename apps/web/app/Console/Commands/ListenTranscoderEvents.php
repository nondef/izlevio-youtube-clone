<?php

namespace App\Console\Commands;

use App\Actions\Transcoding\HandleTranscoderEvent;
use App\Contracts\TranscoderEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dönüştürme servisinin olaylarını (başladı, ilerleme, bitti, başarısız) Redis'teki olay
 * kuyruğundan okuyup videolara uygular. queue:work gibi sürekli açık kalır.
 *
 * Laravel kapalıyken gelen olaylar kuyrukta bekler ve dinleyici açılınca işlenir. Bir olay
 * işlenemezse (ör. veritabanı o an kapalı) onaylanmaz; bir süre sonra yeniden denenir.
 */
class ListenTranscoderEvents extends Command
{
    protected $signature = 'transcoder:listen
        {--once : Bekleyen olayları işleyip çık (testler ve elle çalıştırma için)}
        {--block=5000 : Yeni olay için en fazla kaç milisaniye beklensin}';

    protected $description = 'Dönüştürme servisinin olaylarını Redis olay kuyruğundan dinler ve videolara uygular';

    /** Bu kadar süre onaylanmamış olay (çökmüş ya da işleyemeyen dinleyiciden) yeniden alınır */
    private const STALE_MS = 60_000;

    /** Bir olay bu kadar kez işlenemezse atlanır; kuyruğu sonsuza kadar tıkamasın */
    private const MAX_ATTEMPTS = 5;

    private const BATCH = 50;

    /** @var array<string, int> olay kimliği => başarısız deneme */
    private array $failures = [];

    public function handle(TranscoderEvents $events, HandleTranscoderEvent $handle): int
    {
        $events->ensureGroup();

        // Her dinleyici sürecinin gruptaki adı ayrı olmalı
        $consumer = gethostname().'-'.getmypid();
        $once = (bool) $this->option('once');
        $lastClaim = 0;

        if (! $once) {
            $this->components->info('Dönüştürme olayları dinleniyor. Durdurmak için Ctrl+C.');
        }

        do {
            $batch = [];

            // Arada bir, yarıda kalmış olayları devral (bu dinleyicinin kendi başarısızları dahil)
            if ($once || microtime(true) - $lastClaim > self::STALE_MS / 2000) {
                $lastClaim = microtime(true);
                $batch = $events->claimStale($consumer, $once ? 0 : self::STALE_MS, self::BATCH);
            }

            $batch = $batch ?: $events->read($consumer, self::BATCH, $once ? 0 : (int) $this->option('block'));

            $this->process($events, $handle, $batch);
        } while (! $once || ($batch && ! $this->onlyFailuresLeft($batch)));

        return self::SUCCESS;
    }

    private function process(TranscoderEvents $events, HandleTranscoderEvent $handle, array $batch): void
    {
        foreach ($batch as $id => $fields) {
            try {
                $handle($fields);
                $events->ack([$id]);
                unset($this->failures[$id]);
            } catch (Throwable $e) {
                report($e);
                $this->failures[$id] = ($this->failures[$id] ?? 0) + 1;

                if ($this->failures[$id] >= self::MAX_ATTEMPTS) {
                    Log::error('Dönüştürme olayı işlenemedi, atlanıyor', ['id' => $id, 'fields' => $fields]);
                    $events->ack([$id]);
                    unset($this->failures[$id]);
                }
            }
        }
    }

    /** --once: kalan olayların hepsi bu çalışmada zaten başarısız olduysa döngü biter */
    private function onlyFailuresLeft(array $batch): bool
    {
        return array_diff_key($batch, $this->failures) === [];
    }
}
