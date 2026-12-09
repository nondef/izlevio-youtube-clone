<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moderasyon: şikayetler, yasaklı kelimeler ve videoyu kaldırma.
 * Bu tablolar ayrı yönetim paneli uygulamasından (inertiajs-youtube-clone-admin) da okunup yazılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // Şikayet eden
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            // Video ya da yorum (polimorfik, FK verilemez)
            $table->ulidMorphs('reportable');
            $table->string('reason', 30);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending');
            // Kararı veren yönetici (panelin ayrı veritabanında; e-postası)
            $table->string('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            // Bir kullanıcı bir içeriği bir kez şikayet eder; ikinci şikayet öncekini günceller
            $table->unique(['user_id', 'reportable_type', 'reportable_id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('banned_words', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // Küçük harfle saklanır; sonu "*" ise kelimenin ekli halleri de yakalanır
            $table->string('word', 100)->unique();
            // block: metin kaydedilmez, mask: kelime yıldızlanır
            $table->string('action', 10)->default('mask');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banned_words');
        Schema::dropIfExists('reports');
    }
};
