<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // services/transcoder/ klasöründeki video dönüştürme servisi
    'transcoder' => [
        // İşler bu Redis bağlantısındaki stream'e yazılır (config/database.php → redis)
        'redis_connection' => env('TRANSCODER_REDIS_CONNECTION', 'default'),
        'stream' => env('TRANSCODER_STREAM', 'transcode:jobs'),
        // Servis işin olaylarını (ilerleme, bitti...) bu stream'e yazar;
        // "php artisan transcoder:listen" bu tüketici grubuyla okur
        'events_stream' => env('TRANSCODER_EVENTS_STREAM', 'transcode:events'),
        'events_group' => env('TRANSCODER_EVENTS_GROUP', 'laravel'),
        // Durum sorgulama (videos:sync-transcoding) için servisin HTTP adresi
        'url' => env('TRANSCODER_URL', 'http://127.0.0.1:4000'),
        'token' => env('TRANSCODER_API_TOKEN'),
        // Bir kanalın aynı anda kuyrukta (sırada + işleniyor) en fazla kaç videosu olabilir.
        // Fazlası sırada bekler; böylece çok video yükleyen bir kanal diğerlerini bekletmez.
        'per_channel_limit' => max(1, (int) env('TRANSCODER_PER_CHANNEL_LIMIT', 1)),
    ],

];
