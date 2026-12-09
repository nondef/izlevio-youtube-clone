<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Laravel log dosyalarını (storage/logs/laravel*.log) kayıtlara ayırır: Sistem → Uygulama logları.
 *
 * Kayıt biçimi: "[2026-10-14 10:00:00] local.ERROR: mesaj {bağlam}" ve ardından gelen satırlar
 * (stack trace). Dosyalar çok büyüyebildiği için her dosyanın yalnızca son MAX_BYTES'ı okunur;
 * en yeni kayıtlar oradadır.
 */
final class LogReader
{
    /** Dosya başına okunan en fazla bayt (sondan) */
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Bir kayıtta gösterilen en fazla ayrıntı (stack trace) */
    private const MAX_DETAILS = 20000;

    public const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    private const HEADER = '/^\[(?<time>\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[+-]\d{2}:?\d{2})?)\] (?<env>[\w-]+)\.(?<level>[A-Z]+): (?<message>.*)$/';

    /**
     * Okunabilen kaynaklar: anahtar → [ad, klasör]
     *
     * @return array<string, array{label: string, path: string}>
     */
    public static function sources(): array
    {
        return [
            'web' => ['label' => 'Site', 'path' => config('site.log_path')],
            'admin' => ['label' => 'Panel', 'path' => storage_path('logs')],
        ];
    }

    /**
     * Kaynağın kayıtları, en yeniden eskiye.
     *
     * @return Collection<string, array{id: string, source: string, file: string, time: string, env: string, level: string, message: string, details: string}>
     */
    public static function entries(string $source): Collection
    {
        $path = self::sources()[$source]['path'] ?? null;

        if (! $path || ! is_dir($path)) {
            return collect();
        }

        return collect(glob(rtrim($path, '/\\').DIRECTORY_SEPARATOR.'laravel*.log') ?: [])
            ->sortByDesc(fn (string $file) => filemtime($file))
            ->flatMap(fn (string $file) => self::cachedEntries($source, $file))
            ->sortByDesc('time')
            ->keyBy('id');
    }

    /**
     * Ekran her sayfa, filtre ve aramada bütün dosyaları ister. Dosya değişmedikçe (boyut ve değişiklik
     * zamanı aynı) önceki ayrıştırma kullanılır; genelde yalnızca yazılmakta olan güncel dosya yeniden okunur.
     *
     * @return list<array<string, string>>
     */
    private static function cachedEntries(string $source, string $file): array
    {
        clearstatcache(true, $file);
        $version = filesize($file).'|'.filemtime($file);

        return Cache::remember(
            'log-reader:'.sha1("{$source}|{$file}|{$version}"),
            now()->addHour(),
            fn () => self::parseFile($source, $file),
        );
    }

    /** @return list<array<string, string>> */
    private static function parseFile(string $source, string $file): array
    {
        $size = filesize($file);
        $start = max(0, $size - self::MAX_BYTES);

        $handle = fopen($file, 'rb');
        fseek($handle, $start);
        $text = stream_get_contents($handle);
        fclose($handle);

        $entries = [];
        $current = null;
        $offset = $start;

        foreach (preg_split('/(?<=\n)/', $text) as $line) {
            $lineOffset = $offset;
            $offset += strlen($line);

            if (preg_match(self::HEADER, rtrim($line, "\r\n"), $m)) {
                if ($current) {
                    $entries[] = self::finish($current);
                }

                $current = [
                    // Dosyadaki konum: aynı kayıt sayfalar arasında aynı kimliği taşır
                    'id' => substr(sha1($source.'|'.$file.'|'.$lineOffset), 0, 16),
                    'source' => $source,
                    'file' => basename($file),
                    'time' => str_replace('T', ' ', substr($m['time'], 0, 19)),
                    'env' => $m['env'],
                    'level' => strtolower($m['level']),
                    'message' => $m['message'],
                    'details' => $line,
                ];
            } elseif ($current) {
                // Okumaya bir kaydın ortasından başlandıysa ilk başlığa kadar olan kısım atılır
                $current['details'] .= $line;
            }
        }

        if ($current) {
            $entries[] = self::finish($current);
        }

        return $entries;
    }

    private static function finish(array $entry): array
    {
        // Bağlam (JSON) ve stack trace ayrıntıda; listede mesajın kendisi
        $entry['message'] = Str::limit(trim(Str::before($entry['message'], ' {"')), 300);
        $entry['details'] = Str::limit(rtrim($entry['details']), self::MAX_DETAILS, "\n… (kısaltıldı)");

        return $entry;
    }
}
