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
    | direct kipte parçalar imzalı adreslerle doğrudan depolamaya gider ve imza parçanın
    | boyutunu sınırlamaz; parça boyutunu yalnızca depolamanın önündeki gateway sınırlar
    | (k8s/overlays/local/gateway.conf, media.* sunucusundaki client_max_body_size, parça
    | boyutundan büyük olmalı: UploadRequest::partSizeBytes). Bitirilmeyen oturumlar bir gün
    | sonra silinir; bu sınır o sürede bir kanalın depolamada tutabileceği yeri de sınırlar.
    |
    */

    'max_open_uploads' => (int) env('VIDEO_MAX_OPEN_UPLOADS', 10),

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

    'segment_url_ttl' => max(30, (int) env('VIDEO_SEGMENT_URL_TTL', 300)),

];
