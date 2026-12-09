<?php

// Yönetilen site (inertiajs-youtube-clone)
return [
    // İçerik bağlantıları: {url}/view?v={video}
    'url' => rtrim(env('SITE_URL', 'http://localhost:8000'), '/'),

    // Sitenin log klasörü (Sistem → Uygulama logları); varsayılan: monorepo'daki apps/web
    'log_path' => env('SITE_LOG_PATH', base_path('../web/storage/logs')),
];
