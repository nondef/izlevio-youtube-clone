<?php

// Kaçırılan olaylara karşı yedek: süren dönüştürmelerin durumunu servisten eşitle
Schedule::command('videos:sync-transcoding')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Yasaklı kelime listesi (yönetim panelinden) değiştiyse eski içeriğe de uygula
Schedule::command('moderation:scan --if-changed')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// İlerlemeyen yarım yüklemeleri (VideoUpload) ve dosyalarını sil: normalde bir gün, depolama
// dolmaya başlayınca altı saat sonra (StoragePressure::staleUploadHours)
Schedule::command('model:prune', ['--model' => [\App\Models\VideoUpload::class]])->hourly()->onOneServer();

// Depolama doluluğu: yükleme kısıtları için ölçümü tazele, eşik aşıldıysa uyar
Schedule::command('storage:usage')->everyFifteenMinutes()->onOneServer();

// Dönüştürme kuyruğu metrikleri (log); bekleme ya da başarısızlık eşiği aşılınca uyarı
Schedule::command('videos:transcoding-metrics')->everyFiveMinutes()->onOneServer();

// Sahipsiz dosyalar yalnızca raporlanır; silmek için elle: php artisan storage:orphans --delete
Schedule::command('storage:orphans')->weekly()->onOneServer();
