<?php

namespace App\Console\Commands;

use App\Models\Video;
use App\Models\VideoUpload;
use App\Support\Disks;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hiçbir kayda ait olmayan dosyaları bulur: videoya dönüşmemiş ham dosyalar, kaydı silinmiş yükleme
 * oturumlarının yarım dosyaları ve silinmiş videoların klasörleri (HLS çıktısı, küçük resimler).
 * Bunlar normalde silinir; silme adımı yarıda kalırsa (depolama o an kapalı, süreç çöktü) kalır.
 *
 * Varsayılan olarak yalnızca listeler; --delete ile siler. Süren bir yükleme ya da dönüştürmenin
 * dosyası (kaydı henüz oluşmamış olabilir) silinmesin diye --min-age saatten yeni dosyalara dokunulmaz.
 */
class FindOrphanedFiles extends Command
{
    protected $signature = 'storage:orphans
        {--delete : Bulunan dosyaları sil}
        {--min-age=24 : Bundan yeni (saat) dosyalara dokunulmaz}';

    protected $description = 'Hiçbir kayda ait olmayan video dosyalarını listeler (ya da siler)';

    private int $cutoff;

    /** @var list<array{string, string, int}> disk adı, yol, bayt */
    private array $found = [];

    public function handle(): int
    {
        $this->cutoff = now()->subHours(max(1, (int) $this->option('min-age')))->getTimestamp();

        $this->rawFiles();
        $this->partialUploads();
        $this->videoDirectories('media', Disks::media());
        $this->videoDirectories('videos', Disks::videos());

        if ($this->found === []) {
            $this->components->info('Sahipsiz dosya bulunamadı.');

            return self::SUCCESS;
        }

        $this->table(['Disk', 'Yol', 'MB'], array_map(
            fn ($row) => [$row[0], $row[1], number_format($row[2] / 1024 ** 2, 1)],
            $this->found,
        ));

        $total = number_format(array_sum(array_column($this->found, 2)) / 1024 ** 3, 2);

        // Zamanlanmış çalıştırmanın çıktısını kimse görmez: bulgu log'a da yazılır
        Log::warning('Sahipsiz dosyalar', [
            'count' => count($this->found),
            'gb' => (float) $total,
            'deleted' => (bool) $this->option('delete'),
            'paths' => array_slice(array_map(fn ($row) => "{$row[0]}:{$row[1]}", $this->found), 0, 50),
        ]);

        if (! $this->option('delete')) {
            $this->components->warn(count($this->found)." sahipsiz kayıt, {$total} GB. Silmek için: --delete");

            return self::SUCCESS;
        }

        foreach ($this->found as [$disk, $path]) {
            $this->disk($disk)->directoryExists($path)
                ? Disks::deleteDirectoryQuietly($this->disk($disk), $path)
                : Disks::deleteQuietly($this->disk($disk), $path);
        }

        $this->components->info(count($this->found)." sahipsiz kayıt silindi, {$total} GB.");

        return self::SUCCESS;
    }

    /** Ham videolar: ne bir videonun kaynağı ne de süren bir yüklemenin hedefi */
    private function rawFiles(): void
    {
        // Proxy kipinde (ham disk local) birleştirilen dosya da local diskte durur (VideoUpload::proxyRawPath)
        $sources = Disks::rawVideosAreLocal()
            ? ['local' => Storage::disk('local')]
            : ['raw' => Disks::rawVideos(), 'local' => Storage::disk('local')];

        foreach ($sources as $name => $disk) {
            foreach ($this->files($disk, 'raw-video-files') as $path) {
                $id = pathinfo($path, PATHINFO_FILENAME);

                $owned = Video::where('raw_file_path', $path)->exists()
                    || VideoUpload::where('storage_key', $path)->orWhere('id', $id)->exists();

                if (! $owned) {
                    $this->collect($name, $disk, $path);
                }
            }
        }
    }

    /** Proxy kipinin yarım dosyaları (chunked-uploads/<oturum>.part) */
    private function partialUploads(): void
    {
        $disk = Storage::disk('local');

        foreach ($this->files($disk, 'chunked-uploads') as $path) {
            if (! VideoUpload::whereKey(Str::before(basename($path), '.'))->exists()) {
                $this->collect('local', $disk, $path);
            }
        }
    }

    /** channels/channel-<kanal>/videos/<video>: video silinmişse klasörün tamamı */
    private function videoDirectories(string $name, Filesystem $disk): void
    {
        foreach ($this->directories($disk, 'channels') as $channel) {
            $directories = collect($this->directories($disk, "{$channel}/videos"));
            $existing = Video::whereIn('id', $directories->map(fn ($directory) => basename($directory)))->pluck('id')->all();

            foreach ($directories as $directory) {
                if (in_array(basename($directory), $existing, true)) {
                    continue;
                }

                $files = $this->files($disk, $directory);

                // Klasörde yeni bir dosya varsa (ör. video yeni silindi ve silme sürüyor) dokunulmaz
                if ($files !== [] && collect($files)->every(fn ($file) => $this->isOld($disk, $file))) {
                    $this->found[] = [$name, $directory, collect($files)->sum(fn ($file) => $this->size($disk, $file))];
                }
            }
        }
    }

    private function collect(string $name, Filesystem $disk, string $path): void
    {
        if ($this->isOld($disk, $path)) {
            $this->found[] = [$name, $path, $this->size($disk, $path)];
        }
    }

    private function isOld(Filesystem $disk, string $path): bool
    {
        return rescue(fn () => $disk->lastModified($path) < $this->cutoff, false, report: false);
    }

    private function size(Filesystem $disk, string $path): int
    {
        return rescue(fn () => $disk->size($path), 0, report: false);
    }

    /** @return list<string> */
    private function files(Filesystem $disk, string $directory): array
    {
        return $this->list(fn () => $disk->allFiles($directory), $directory);
    }

    /** @return list<string> */
    private function directories(Filesystem $disk, string $directory): array
    {
        return $this->list(fn () => $disk->directories($directory), $directory);
    }

    private function list(callable $read, string $directory): array
    {
        try {
            return $read();
        } catch (Throwable $e) {
            $this->components->error("{$directory} okunamadı: {$e->getMessage()}");

            return [];
        }
    }

    private function disk(string $name): Filesystem
    {
        return match ($name) {
            'raw' => Disks::rawVideos(),
            'local' => Storage::disk('local'),
            'media' => Disks::media(),
            'videos' => Disks::videos(),
        };
    }
}
