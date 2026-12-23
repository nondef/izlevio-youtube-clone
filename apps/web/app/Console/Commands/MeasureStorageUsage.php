<?php

namespace App\Console\Commands;

use App\Models\Video;
use App\Support\Uploads\StoragePressure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Depolama doluluğunu yeniden ölçer (bkz. StoragePressure) ve eşik aşıldıysa uyarı loglar.
 * Yükleme kısıtları ölçümü önbellekten okur; bu komut önbelleği tazeler.
 */
class MeasureStorageUsage extends Command
{
    protected $signature = 'storage:usage';

    protected $description = 'Depolama doluluğunu ölçer ve eşikleri aşınca uyarır';

    public function handle(): int
    {
        $used = StoragePressure::usedBytes(fresh: true);
        $capacity = StoragePressure::capacityBytes();
        $unmeasured = Video::whereNull('storage_bytes')->whereNotNull('processed_file_path')->count();

        $this->components->twoColumnDetail('Kullanılan (tahmin)', $this->gb($used));

        if ($unmeasured) {
            // storage_bytes sütunundan önce dönüştürülmüş videolar: gerçek doluluk bundan fazladır
            $this->components->warn("{$unmeasured} videonun boyutu bilinmiyor; tahmine dahil değil.");
        }

        if ($capacity === null) {
            $this->components->info('Kapasite tanımlı değil (STORAGE_CAPACITY_GB); doluluk kısıtları kapalı.');

            return self::SUCCESS;
        }

        $ratio = $used / $capacity;
        $level = StoragePressure::level($ratio);

        $this->components->twoColumnDetail('Kapasite', $this->gb($capacity));
        $this->components->twoColumnDetail('Doluluk', number_format($ratio * 100, 1).'% ('.$level.')');

        if ($level !== StoragePressure::NORMAL) {
            Log::warning('Depolama dolmak üzere', [
                'percent' => round($ratio * 100, 1),
                'level' => $level,
                'used_gb' => round($used / 1024 ** 3, 2),
                'capacity_gb' => round($capacity / 1024 ** 3, 2),
                'unmeasured_videos' => $unmeasured,
            ]);
        }

        return self::SUCCESS;
    }

    private function gb(int $bytes): string
    {
        return number_format($bytes / 1024 ** 3, 2).' GB';
    }
}
