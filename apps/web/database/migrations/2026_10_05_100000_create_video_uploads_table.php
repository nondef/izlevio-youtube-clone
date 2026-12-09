<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parça parça süren (devam ettirilebilir) yüklemeler. Yükleme bitince satır silinir
     * ve video oluşturulur; yarıda kalanlar bir gün sonra temizlenir.
     */
    public function up(): void
    {
        Schema::create('video_uploads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('channel_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('received')->default(0);
            $table->string('storage_key')->nullable();
            $table->string('storage_upload_id')->nullable();
            $table->unsignedInteger('part_size')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_uploads');
    }
};
