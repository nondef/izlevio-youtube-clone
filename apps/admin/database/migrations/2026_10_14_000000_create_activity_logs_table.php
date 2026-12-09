<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yöneticilerin işlem geçmişi (panelin kendi veritabanında). Kayıtlar değiştirilmez ve silinmez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            // İşlemi yapan yönetici; başarısız girişte boş
            $table->foreignId('user_id')->nullable();
            // Yöneticinin o anki e-postası (hesap silinse de okunabilsin); başarısız girişte denenen e-posta
            $table->string('admin_email')->nullable();
            $table->string('action', 40);
            // İşlemin konusu: video, comment, user, report, banned_word
            $table->string('subject_type', 20)->nullable();
            $table->string('subject_id')->nullable();
            // Konunun o anki adı (video başlığı, yorumun başı…); konu sonradan silinse de okunur
            $table->string('subject_label')->nullable();
            $table->string('subject_url')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['action', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
