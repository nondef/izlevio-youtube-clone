<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            // Kanal sayfasındaki "Popüler" sıralaması (ChannelPageController: kanalın videoları view_count'a göre)
            $table->index(['channel_id', 'view_count']);
        });
    }

    public function down(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->dropIndex(['channel_id', 'view_count']);
        });
    }
};
