<?php

// Kaçırılan olaylara karşı yedek: süren dönüştürmelerin durumunu servisten eşitle
Schedule::command('videos:sync-transcoding')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Yasaklı kelime listesi (yönetim panelinden) değiştiyse eski içeriğe de uygula
Schedule::command('moderation:scan --if-changed')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Bir gündür ilerlemeyen yarım yüklemeleri (VideoUpload) ve dosyalarını sil
Schedule::command('model:prune', ['--model' => [\App\Models\VideoUpload::class]])->daily()->onOneServer();
