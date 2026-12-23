<?php

return [

    /*
    |--------------------------------------------------------------------------
    | En büyük video boyutu (MB)
    |--------------------------------------------------------------------------
    |
    | Uygulamanın kabul ettiği sınır. Video parça parça yüklendiği için PHP'nin
    | kendi sınırları (php.ini'deki upload_max_filesize ve post_max_size) bundan
    | küçük olabilir; parça boyutu post_max_size'a göre ayarlanır.
    |
    */

    'max_upload_mb' => (int) env('VIDEO_MAX_UPLOAD_MB', 500),

    /*
    |--------------------------------------------------------------------------
    | Bir kanalın aynı anda açık tutabileceği yükleme oturumu
    |--------------------------------------------------------------------------
    |
    | Kanal başına; çoğu kişi videoları tek tek yükler. Proxy kipinde (RAW_VIDEO_DISK=local)
    | yarım dosyalar web sunucusunun kendi diskinde durur: bütün parça istekleri aynı sunucuya
    | gitmelidir. Birden fazla web sunucusunda ya oturum yapışkanlığı ya da direct kip gerekir.
    |
    | direct kipte parçalar imzalı adreslerle doğrudan depolamaya gider ve imza parçanın
    | boyutunu sınırlamaz; parça boyutunu yalnızca depolamanın önündeki gateway sınırlar
    | (k8s/overlays/local/gateway.conf, media.* sunucusundaki client_max_body_size, parça
    | boyutundan büyük olmalı: UploadRequest::partSizeBytes). Bitirilmeyen oturumlar bir gün
    | sonra silinir; bu sınır o sürede bir kanalın depolamada tutabileceği yeri de sınırlar.
    |
    */

    'max_open_uploads' => (int) env('VIDEO_MAX_OPEN_UPLOADS', 2),

    /*
    |--------------------------------------------------------------------------
    | Video sınırları
    |--------------------------------------------------------------------------
    |
    | Süre ve çözünürlük ancak dosya incelenince bilinir: dönüştürme servisi kaynağı ffprobe ile
    | okur ve sınırı aşanı dönüştürmeden reddeder (işle birlikte gönderilir, bkz.
    | RedisStreamTranscoder). Yükleme açılırken yalnızca kanalın var olan videolarının süreleri
    | bilinir; bu yüzden günlük süre ve kanal kotası son videoyla bir miktar aşılabilir.
    |
    */

    'max_duration_seconds' => (int) env('VIDEO_MAX_DURATION_SECONDS', 15 * 60),

    // Kaynağın kısa kenarı (dikey videoda genişlik); 2160 = 4K
    'max_source_height' => (int) env('VIDEO_MAX_SOURCE_HEIGHT', 2160),

    /*
    |--------------------------------------------------------------------------
    | Kanal başına yükleme kotaları
    |--------------------------------------------------------------------------
    |
    | Günlük sınırlar son 24 saatte oluşturulan videolara (ve açık oturumlara) bakar; vazgeçilen
    | yükleme sayılmaz. Depolama %85 dolunca günlük sınırlar yarıya iner (bkz. storage).
    |
    */

    'daily_videos' => (int) env('VIDEO_DAILY_VIDEOS', 5),

    'daily_minutes' => (int) env('VIDEO_DAILY_MINUTES', 30),

    // Kanalın bütün videolarının toplam süresi (5 saat ≈ 20 GB HLS çıktısı)
    'channel_quota_minutes' => (int) env('VIDEO_CHANNEL_QUOTA_MINUTES', 5 * 60),

    // Yükleme oturumu açma isteği (kullanıcı ya da IP başına; bkz. AppServiceProvider "uploads")
    'hourly_upload_sessions' => (int) env('VIDEO_HOURLY_UPLOAD_SESSIONS', 5),

    'daily_upload_sessions' => (int) env('VIDEO_DAILY_UPLOAD_SESSIONS', 100),

    /*
    |--------------------------------------------------------------------------
    | Depolama doluluğu
    |--------------------------------------------------------------------------
    |
    | capacity_gb tanımlı değilse aşağıdakilerin hiçbiri çalışmaz. Doluluk, veritabanındaki
    | boyutlardan tahmin edilir (bkz. App\Support\Uploads\StoragePressure): videoların HLS
    | çıktısı (videos.storage_bytes) ve süren yüklemeler. Yükleme bitip dönüştürülmeyi bekleyen
    | ham dosyalar ve küçük resimler sayılmaz.
    |
    |  warn_at      uyarı loglanır, yarım yüklemeler 1 gün yerine 6 saatte silinir
    |  restrict_at  günlük sınırlar yarıya iner, restricted_max_rendition üstü kalite üretilmez
    |  close_at     yeni yükleme oturumu açılmaz (503)
    |
    | Yeni yükleme, boş alan dosya boyutunun admission_factor katından azsa reddedilir (ham dosya
    | + dönüştürme sırasında çıktı).
    |
    */

    'storage' => [
        'capacity_gb' => env('STORAGE_CAPACITY_GB') ? (float) env('STORAGE_CAPACITY_GB') : null,
        'warn_at' => 0.70,
        'restrict_at' => 0.85,
        'close_at' => 0.95,
        'admission_factor' => 3,
        'restricted_max_rendition' => 720,
    ],

    /*
    |--------------------------------------------------------------------------
    | Video parçalarının imzalı adres süresi (saniye)
    |--------------------------------------------------------------------------
    |
    | Oynatıcı her HLS parçasını Laravel'den ister; videoyu görebiliyorsa depolamadaki parçanın
    | kısa ömürlü imzalı adresine yönlendirilir. Video gizlenince ya da kaldırılınca yeni istekler
    | hemen 404 alır; daha önce verilmiş adresler en fazla bu süre kadar çalışır.
    |
    */

    // Dönüştürmeyi bu kadar dakikadır bekleyen iş varsa videos:transcoding-metrics uyarı loglar
    'transcoding_wait_warn_minutes' => (int) env('VIDEO_TRANSCODING_WAIT_WARN_MINUTES', 30),

    'segment_url_ttl' => max(30, (int) env('VIDEO_SEGMENT_URL_TTL', 300)),

];
