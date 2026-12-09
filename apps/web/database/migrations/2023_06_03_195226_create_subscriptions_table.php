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
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('channel_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // Bir kanala bir kez abone olunur; "abone miyim?" sorgusu da bunu kullanır
            $table->unique(['user_id', 'channel_id']);
            // Kanalın aboneleri ve dönemlik abone sayısı (Stüdyo)
            $table->index(['channel_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
