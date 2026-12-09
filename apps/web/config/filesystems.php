<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            // Göreli adres: sayfa hangi alan adından açıldıysa dosyalar da oradan yüklenir.
            // (APP_URL'e bağlamak, localhost / 127.0.0.1 farkında oynatıcıda CORS hatası verir.)
            // CDN gibi farklı bir alan adı için PUBLIC_DISK_URL tanımlanabilir.
            'url' => rtrim(env('PUBLIC_DISK_URL', '/storage'), '/'),
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
         * Nesne depolama: Docker'daki SeaweedFS (bkz. services/transcoder/docker-compose.yml) ya da
         * herhangi bir S3 uyumlu servis (Cloudflare R2, AWS S3, Backblaze B2). Servis
         * değişirse yalnızca .env'deki S3_* değerleri değişir.
         */

        // Herkese açık dosyalar: küçük resimler, kanal fotoğrafları (HLS videolar 'videos' diskinde)
        'media' => [
            'driver' => 's3',
            'key' => env('S3_ACCESS_KEY'),
            'secret' => env('S3_SECRET_KEY'),
            'region' => env('S3_REGION', 'us-east-1'),
            'endpoint' => env('S3_ENDPOINT', 'http://127.0.0.1:8333'),
            'use_path_style_endpoint' => (bool) env('S3_PATH_STYLE', true),
            'bucket' => env('S3_MEDIA_BUCKET', 'media'),
            // Tarayıcının dosyalara ulaştığı adres (bucket herkese açık okunur)
            'url' => rtrim(env('S3_MEDIA_URL', 'http://127.0.0.1:8333/media'), '/'),
            'throw' => true,
            'report' => false,
        ],

        // Dönüştürülmüş videolar (HLS). Bucket anonim okunamaz: oynatma listeleri ve parçalar yalnızca
        // Laravel üzerinden verilir (VideoMediaController, VideoPolicy::view). Parçalar kısa ömürlü
        // imzalı adreslere yönlendirilir; adresler tarayıcının ulaştığı public_endpoint ile imzalanır.
        'videos' => [
            'driver' => 's3',
            'key' => env('S3_ACCESS_KEY'),
            'secret' => env('S3_SECRET_KEY'),
            'region' => env('S3_REGION', 'us-east-1'),
            'endpoint' => env('S3_ENDPOINT', 'http://127.0.0.1:8333'),
            'use_path_style_endpoint' => (bool) env('S3_PATH_STYLE', true),
            'bucket' => env('S3_VIDEOS_BUCKET', 'videos'),
            'public_endpoint' => env('S3_PUBLIC_ENDPOINT'),
            'throw' => true,
            'report' => false,
        ],

        // Nesne depolama olmadan (MEDIA_DISK=public) HLS videolar: herkese açık klasörün dışında
        // durur, dosyalar Laravel üzerinden verilir. Dönüştürme servisinin OUTPUT_ROOT'u burasıdır.
        'videos-local' => [
            'driver' => 'local',
            'root' => storage_path('app/private/videos'),
            'throw' => false,
            'report' => false,
        ],

        // Gizli dosyalar: dönüştürülmeyi bekleyen ham videolar
        'uploads' => [
            'driver' => 's3',
            'key' => env('S3_ACCESS_KEY'),
            'secret' => env('S3_SECRET_KEY'),
            'region' => env('S3_REGION', 'us-east-1'),
            'endpoint' => env('S3_ENDPOINT', 'http://127.0.0.1:8333'),
            'use_path_style_endpoint' => (bool) env('S3_PATH_STYLE', true),
            'bucket' => env('S3_UPLOADS_BUCKET', 'uploads'),
            // Tarayıcı videoyu doğrudan buraya yükler. Depolamaya tarayıcıdan farklı bir
            // adresle ulaşılıyorsa (ör. Laravel Docker içinde "storage:8333" kullanırken)
            // imzalı adresler bu adresle üretilir; boşsa S3_ENDPOINT kullanılır.
            'public_endpoint' => env('S3_PUBLIC_ENDPOINT'),
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Uygulama dosyalarının diskleri
    |--------------------------------------------------------------------------
    |
    | media: herkese açık dosyalar, videos: dönüştürülmüş (HLS) videolar, raw_videos:
    | ham videolar. Nesne depolama olmadan çalışmak için MEDIA_DISK=public ve
    | RAW_VIDEO_DISK=local yapılır (videos o zaman kendiliğinden videos-local olur);
    | bu durumda dönüştürme servisi de STORAGE_DRIVER=fs ile çalışmalıdır.
    |
    */

    'media_disk' => env('MEDIA_DISK', 'media'),

    'videos_disk' => env('VIDEOS_DISK', env('MEDIA_DISK', 'media') === 'public' ? 'videos-local' : 'videos'),

    'raw_video_disk' => env('RAW_VIDEO_DISK', 'uploads'),

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
