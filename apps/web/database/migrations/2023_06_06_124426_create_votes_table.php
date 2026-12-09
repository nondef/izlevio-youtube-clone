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
        Schema::create('votes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->enum('type', ['up', 'down'])->default('up');
            // Polimorfik: video ya da yorum (FK verilemez)
            $table->ulidMorphs('voteable');
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // Bir içeriğe kullanıcı başına tek oy; "oyum ne?" sorgusu da bunu kullanır
            $table->unique(['user_id', 'voteable_type', 'voteable_id']);
            // İçeriğin beğeni / beğenmeme sayıları
            $table->index(['voteable_type', 'voteable_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('votes');
    }
};
