<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Videonun HLS çıktısının depolamada kapladığı yer; dönüştürme servisi sonuçla birlikte bildirir.
 * Depolama doluluğu (StoragePressure) buna dayanır. Bu sütundan önce dönüştürülmüş videolarda boştur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->unsignedBigInteger('storage_bytes')->nullable()->after('duration');
        });
    }

    public function down(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->dropColumn('storage_bytes');
        });
    }
};
