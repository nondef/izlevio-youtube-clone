<?php

namespace App\Support\Uploads;

use App\Models\VideoUpload;
use Illuminate\Support\Facades\Cache;

/**
 * Aynı yüklemede aynı anda tek işlem (ör. iki sekme aynı parçayı ya da bitirme isteğini gönderir).
 */
final class UploadLock
{
    private const SECONDS = 60;

    /**
     * Kilit alınırsa $task güncel yüklemeyle çalışır; alınamazsa $busy çalışır (tarayıcı güncel
     * durumu alıp tekrar dener).
     */
    public static function run(VideoUpload $upload, callable $task, callable $busy): mixed
    {
        $lock = Cache::lock("video-upload:{$upload->id}", self::SECONDS);

        if (! $lock->get()) {
            return $busy($upload);
        }

        try {
            return $task($upload->refresh());
        } finally {
            $lock->release();
        }
    }
}
