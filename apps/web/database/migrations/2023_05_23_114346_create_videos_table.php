<?php

use App\Enums\VideoPublished;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('videos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('channel_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            // TODO: ulid id olabilir
            $table->string('category', 30)->nullable();
            $table->string('thumbnail')->nullable();
            $table->unsignedBigInteger('view_count')->default(0);
            $table->unsignedInteger('duration')->default(0);
            $table->boolean('is_published')->default(VideoPublished::UNPUBLISHED->value);
            // Yüklenen kaynak dosya; işlenince silinir, yeniden denemede tekrar kullanılır
            $table->string('raw_file_path')->nullable();
            // Oynatılan HLS listesi
            $table->string('processed_file_path')->nullable();
            // İlk kalite hazır olunca dolar (işleme durumu: video_transcodes)
            $table->timestamp('playable_at')->nullable();
            $table->timestamp('subscribers_notified_at')->nullable();
            // Yönetici tarafından kaldırılan video: kanal sahibi yeniden yayınlayamaz, sitede görünmez
            $table->timestamp('blocked_at')->nullable();
            $table->timestamps();

            // Ana sayfa ve "sıradaki videolar" (Video::scopePublished); playable_at satırda süzülür
            $table->index(['is_published', 'blocked_at', 'created_at'], 'videos_feed_index');
            // Kanal sayfası ve Stüdyo listeleri
            $table->index(['channel_id', 'created_at']);
            $table->index(['category', 'is_published', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('videos');
    }
};
