<?php

namespace Database\Seeders;

use App\Enums\BannedWordAction;
use App\Support\WordFilter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Başlangıç yasaklı kelime listesi (database/data/banned_words.php).
 *
 * Yalnızca eksik kelimeler eklenir: panelde eylemi değiştirilen kelimeye dokunulmaz, tekrar
 * çalıştırmak güvenlidir. Panelden silinen bir kelime ise seeder yeniden çalışınca geri gelir.
 * Eski içerik, sitenin zamanlanmış görevi (moderation:scan) tarafından birkaç dakika içinde taranır.
 *
 * Çalıştırmak: php artisan db:seed --class=BannedWordSeeder
 */
class BannedWordSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = collect(require database_path('data/banned_words.php'))
            ->flatMap(fn (array $words, string $action) => collect($words)->map(fn (string $word) => [
                // Model olmadan eklendiği için kimlik ve küçük harf burada üretilir (bkz. BannedWord::saving)
                'id' => strtolower((string) Str::ulid()),
                'word' => WordFilter::normalize($word),
                'action' => BannedWordAction::from($action)->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]))
            ->unique('word')
            ->values();

        $before = DB::table('banned_words')->count();

        // word benzersiz: var olan kelime atlanır
        $rows->chunk(500)->each(fn ($chunk) => DB::table('banned_words')->insertOrIgnore($chunk->all()));

        $added = DB::table('banned_words')->count() - $before;

        $this->command?->info("{$rows->count()} kelimeden {$added} tanesi eklendi; diğerleri zaten listedeydi.");
    }
}
