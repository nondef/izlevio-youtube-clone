<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bildirimin kişisi, videosu ve yorumu JSON (data) yerine indeksli sütunlardan sorgulanır
 * (bkz. DatabaseNotificationChannel). Yabancı anahtar yok: yorum silinse de yanıt bildirimi
 * kalır, video silinince bildirimler DeleteVideo'da silinir. Var olan kayıtlar JSON'dan doldurulur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->ulid('actor_id')->nullable()->after('notifiable_id')->index();
            $table->ulid('video_id')->nullable()->after('actor_id')->index();
            $table->ulid('comment_id')->nullable()->after('video_id')->index();
        });

        DB::table('notifications')->select(['id', 'data'])->orderBy('id')->lazyById(500, 'id')
            ->each(function ($notification) {
                $data = json_decode($notification->data, true) ?: [];

                DB::table('notifications')->where('id', $notification->id)->update([
                    'actor_id' => $data['actor']['id'] ?? null,
                    'video_id' => $data['video']['id'] ?? null,
                    'comment_id' => $data['comment']['id'] ?? null,
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['actor_id']);
            $table->dropIndex(['video_id']);
            $table->dropIndex(['comment_id']);
            $table->dropColumn(['actor_id', 'video_id', 'comment_id']);
        });
    }
};
