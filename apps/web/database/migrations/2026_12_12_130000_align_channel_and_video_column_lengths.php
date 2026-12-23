<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sütun uzunlukları doğrulamayla eşitlenir (SettingRequest: kanal adı 60, kullanıcı adı 30;
 * VideoUpdateRequest: başlık 100) ve kanal adı veritabanında da benzersiz olur.
 *
 * Var olan veri yeni sınırlara uymuyorsa hiçbir değişiklik yapılmadan durur: veri sessizce
 * kırpılmaz ya da yeniden adlandırılmaz; önce elle düzeltilmelidir.
 */
return new class extends Migration
{
    private const LIMITS = [
        ['channels', 'name', 60],
        ['channels', 'identifier', 30],
        ['videos', 'title', 100],
    ];

    public function up(): void
    {
        $this->ensureDataFits();

        Schema::table('channels', function (Blueprint $table) {
            $table->string('name', 60)->change();
            $table->string('identifier', 30)->change();
            $table->unique('name');
        });

        Schema::table('videos', function (Blueprint $table) {
            $table->string('title', 100)->change();
        });
    }

    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->string('name')->change();
            $table->string('identifier')->change();
        });

        Schema::table('videos', function (Blueprint $table) {
            $table->string('title')->change();
        });
    }

    private function ensureDataFits(): void
    {
        $problems = [];
        // MySQL'de length() bayt sayar (Türkçe harfler iki bayt); karakter sayısı char_length
        $length = DB::getDriverName() === 'sqlite' ? 'length' : 'char_length';

        foreach (self::LIMITS as [$table, $column, $max]) {
            $count = DB::table($table)->whereRaw("{$length}({$column}) > ?", [$max])->count();

            if ($count) {
                $problems[] = "{$table}.{$column}: {$count} kayıt {$max} karakterden uzun";
            }
        }

        $duplicates = DB::table('channels')->select('name')->groupBy('name')->havingRaw('count(*) > 1')->pluck('name');

        if ($duplicates->isNotEmpty()) {
            $problems[] = 'channels.name tekrar eden adlar: '.$duplicates->implode(', ');
        }

        if ($problems) {
            throw new RuntimeException("Sütunlar daraltılamadı; önce şu kayıtları düzeltin:\n- ".implode("\n- ", $problems));
        }
    }
};
