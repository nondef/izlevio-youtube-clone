<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Video araması (SearchResultsController) için başlık + açıklama üzerinde FULLTEXT dizini.
 *
 * ngram ayrıştırıcı metni ikili harf gruplarına böler: "%kelime%" gibi kelimenin içinde de
 * eşleşir (Türkçe ekler: "tatil" → "tatilde"), ama dizin kullanır. Yalnızca MySQL; testlerin
 * SQLite'ı FULLTEXT desteklemez, orada arama LIKE ile yapılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // Varsayılan stopword listesi "a", "i" gibi tek harfleri içerir ve ngram bunları içeren her
        // ikiliyi dizine almaz; Türkçe metinde aramanın yarısı kırılırdı. Liste dizin oluşturulurken
        // bağlanır (services/database/conf/my.cnf'de de kapalı).
        DB::statement('SET SESSION innodb_ft_enable_stopword = OFF');
        DB::statement('ALTER TABLE videos ADD FULLTEXT INDEX videos_search_fulltext (title, description) WITH PARSER ngram');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE videos DROP INDEX videos_search_fulltext');
    }
};
