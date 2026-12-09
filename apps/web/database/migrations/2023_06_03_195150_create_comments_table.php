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
        Schema::create('comments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('comment_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('video_id')->constrained()->cascadeOnDelete();
            $table->text('content');

            $table->timestamps();
            $table->timestamp('pinned_at')->nullable();
            $table->timestamp('hearted_at')->nullable();
            $table->timestamp('hidden_at')->nullable();

            // Videonun yorumları, en yeniden eskiye
            $table->index(['video_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
