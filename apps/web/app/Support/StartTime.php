<?php

namespace App\Support;

/**
 * Paylaşılan bağlantılardaki başlangıç zamanı (saniye).
 * İzleme sayfasında ?t=, yerleştirmede ?start= ile; biçimler: 90, 90s, 1m30s, 1h2m3s, 1:30, 1:02:03
 */
final class StartTime
{
    public static function parse(mixed $value, ?int $duration = null): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);
        $seconds = null;

        if (preg_match('/^\d+$/', $value)) {
            $seconds = (int) $value;
        } elseif ($value !== '' && preg_match('/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?$/i', $value, $parts)) {
            $seconds = (int) ($parts[1] ?? 0) * 3600 + (int) ($parts[2] ?? 0) * 60 + (int) ($parts[3] ?? 0);
        } elseif (preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})$/', $value, $parts)) {
            $seconds = (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) $parts[3];
        }

        // Geçersiz, sıfır ya da videonun sonunu aşan zaman: video baştan başlar
        if (! $seconds || ($duration && $seconds >= $duration)) {
            return null;
        }

        return $seconds;
    }
}
