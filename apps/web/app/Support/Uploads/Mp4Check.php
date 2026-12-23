<?php

namespace App\Support\Uploads;

/** Yüklenen dosyanın gerçekten MP4 olup olmadığı (uzantıya değil içeriğe bakılır) */
final class Mp4Check
{
    /** Kabul edilen dosya türleri */
    public const array MIME_TYPES = ['video/mp4', 'application/mp4'];

    /** Diskteki dosya */
    public static function file(string $path): bool
    {
        return self::accepted((new \finfo(FILEINFO_MIME_TYPE))->file($path));
    }

    /** Dosyanın başı (ör. nesne depolamadan okunan ilk baytlar) */
    public static function bytes(string $head): bool
    {
        return self::accepted((new \finfo(FILEINFO_MIME_TYPE))->buffer($head));
    }

    private static function accepted(string|false $mime): bool
    {
        return in_array($mime, self::MIME_TYPES, true);
    }
}
