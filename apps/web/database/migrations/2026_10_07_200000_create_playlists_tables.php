<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playlists', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
            $table->index(['user_id', 'is_public']);
        });

        Schema::create('playlist_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('playlist_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('video_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // Bir video listeye bir kez eklenir; liste eklenme sırasıyla gösterilir
            $table->unique(['playlist_id', 'video_id']);
            $table->index(['playlist_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('playlist_items');
        Schema::dropIfExists('playlists');
    }
};
