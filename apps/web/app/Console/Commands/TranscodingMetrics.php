<?php

namespace App\Console\Commands;

use App\Enums\TranscodeStatus;
use App\Models\VideoTranscode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Dönüştürme kuyruğunun durumu: bekleyen iş sayısı, en uzun bekleme, son 24 saatin başarısızlık
 * oranı. Değerler yapılandırılmış log olarak yazılır (log tabanlı panel ve uyarı için); bekleme
 * video.transcoding_wait_warn_minutes'ı ya da başarısızlık oranı %20'yi aşınca uyarı düzeyinde.
 *
 * Kaynak Laravel'in kendi kaydı (video_transcodes); servisin Redis kuyruğuna bakılmaz.
 */
class TranscodingMetrics extends Command
{
    protected $signature = 'videos:transcoding-metrics';

    protected $description = 'Dönüştürme kuyruğunun derinliğini, bekleme süresini ve başarısızlık oranını raporlar';

    private const FAILURE_WARN_RATE = 0.2;

    public function handle(): int
    {
        $waiting = VideoTranscode::whereIn('status', [TranscodeStatus::Pending, TranscodeStatus::Queued]);
        $oldest = (clone $waiting)->min('created_at');

        $finished = VideoTranscode::whereIn('status', [TranscodeStatus::Ready, TranscodeStatus::Failed])
            ->where('updated_at', '>=', now()->subDay())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $failed = (int) ($finished[TranscodeStatus::Failed->value] ?? 0);
        $done = $failed + (int) ($finished[TranscodeStatus::Ready->value] ?? 0);

        $metrics = [
            'waiting' => (clone $waiting)->count(),
            'processing' => VideoTranscode::where('status', TranscodeStatus::Processing)->count(),
            'oldest_wait_minutes' => $oldest ? (int) now()->diffInMinutes($oldest, absolute: true) : 0,
            'finished_24h' => $done,
            'failed_24h' => $failed,
            'failure_rate_24h' => $done ? round($failed / $done, 3) : 0.0,
        ];

        $this->table(['Ölçüm', 'Değer'], collect($metrics)->map(fn ($value, $name) => [$name, $value])->values()->all());

        $alarming = $metrics['oldest_wait_minutes'] >= config('video.transcoding_wait_warn_minutes')
            || ($done >= 5 && $metrics['failure_rate_24h'] >= self::FAILURE_WARN_RATE);

        Log::log($alarming ? 'warning' : 'info', 'Dönüştürme kuyruğu', $metrics);

        return self::SUCCESS;
    }
}
