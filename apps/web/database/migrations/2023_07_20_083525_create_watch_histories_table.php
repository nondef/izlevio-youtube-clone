<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('watch_histories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // İzleyen kullanıcı (kanalı olmasa da geçmişi tutulur)
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('video_id')->constrained()->cascadeOnDelete();
            // Kaldığı saniye
            $table->unsignedInteger('position')->nullable();
            // Kullanıcı geçmişinden kaldırdı; stüdyo istatistikleri için silinmez
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();

            // Video başına tek kayıt (WatchHistoryController::firstOrCreate); "izledim mi?" de bunu kullanır
            $table->unique(['user_id', 'video_id']);
            // İzleme geçmişi sayfası: en son izlenenler
            $table->index(['user_id', 'updated_at']);
            // Stüdyo istatistikleri: videoların günlük izlenmeleri
            $table->index(['video_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('watch_histories');
    }
};
