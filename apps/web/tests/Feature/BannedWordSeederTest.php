<?php

namespace Tests\Feature;

use App\Enums\BannedWordAction;
use App\Models\BannedWord;
use App\Support\WordFilter;
use Database\Seeders\BannedWordSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Başlangıç yasaklı kelime listesi (database/data/banned_words.php): her kelime çalışıyor mu,
 * masum metin yakalanıyor mu? Listeye kelime eklerken masum metin listesini de büyütün.
 */
class BannedWordSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Listede olmaması gereken eşleşmeler: başka kelimeyle çakışan kökler, Türkçe ı/i, İngilizce */
    private const INNOCENT = [
        // Türkçe: çakışan kökler
        'Şikayetimi iletmek istiyorum', 'sikayet ettim ama cevap yok', 'Amca bugün geldi', 'Amaç belli',
        'Ananas aldım', 'Ananı ara, merak ediyor', 'Bacını okuldan al', 'Ecdadına rahmet olsun',
        'Buraya koyayım mı?', 'Kutuyu içeri sokarım', 'Amin', 'Amina ile tanıştım', 'Malatya\'ya gittim',
        'Mal sahibi geldi', 'Göteborg güzel bir şehir', 'Gotik mimari', 'Piknik yaptık', 'Yarar sağladı',
        'Taşıma işi', 'Kafasız ceset bulundu', 'Sıçrayış yaptı', 'Salkım saçak', 'Pişmanım',
        // Türkçe: ı/i ayrımı ("sik" ailesi listede)
        'Sık sık gelirim', 'SIK SIK', 'Canım çok sıktı', 'Trafik çok sıkışık', 'Sıkışmak istemem',
        'Sıkılmış görünüyorsun', 'Bir sıkım limon', 'Sıkıcı bir film', 'SIKINTI VAR', 'Sıkıldım',
        // İngilizce
        'I am here', 'Got it, thanks', 'This class is great', 'Pass the assistant', 'Scunthorpe United',
        'Cocktail party', 'Dickens wrote novels', 'Shiitake mushrooms', 'Fire retardant', 'Wankel engine',
        'Assessment', 'Bassist', 'Cumulative score', 'Magna cum laude', 'Arsenal won', 'Spice it up',
        'Niger and Nigeria', 'Titanic', 'Sussex and Essex', 'Hello world', 'Negro is Spanish for black',
    ];

    /** Listenin yakalaması gereken yazımlar (kaçış yazımları dahil) */
    private const PROFANE = [
        'amk ya', 'A.M.K', 'siktir git', 's1kt1r', 'orospu', 'oruspu yok ama orospu var', 'oç',
        'aptalsın', 'gerizekali', 'GERİZEKALI', 'SEREFSIZ', 'şerefsizler', 'yavsak', 'p1ç',
        'fuck you', 'f*ck', 'shit', 'bullshit', 'asshole', 'b1tch', 'motherfucker',
    ];

    private function words(): array
    {
        return collect(require database_path('data/banned_words.php'))
            ->flatten()
            ->map(fn (string $word) => WordFilter::normalize($word))
            ->unique()
            ->values()
            ->all();
    }

    public function test_seeder_adds_every_word_once_and_keeps_panel_changes(): void
    {
        $this->seed(BannedWordSeeder::class);
        $this->assertSame(count($this->words()), BannedWord::count());

        // Panelde eylemi değiştirilen kelime ikinci çalıştırmada korunur
        BannedWord::firstWhere('word', 'aptal*')->update(['action' => BannedWordAction::Block]);
        $this->seed(BannedWordSeeder::class);

        $this->assertSame(count($this->words()), BannedWord::count());
        $this->assertSame(BannedWordAction::Block, BannedWord::firstWhere('word', 'aptal*')->action);
    }

    public function test_every_word_matches_itself(): void
    {
        $this->seed(BannedWordSeeder::class);

        foreach ($this->words() as $word) {
            $this->assertTrue(WordFilter::matchesAny(rtrim($word, '*')), "Kendini yakalamıyor: {$word}");
        }
    }

    public function test_innocent_text_is_not_caught(): void
    {
        $this->seed(BannedWordSeeder::class);

        foreach (self::INNOCENT as $text) {
            $this->assertSame($text, WordFilter::mask($text, includeBlocked: true), "Masum metin yakalandı: {$text}");
        }
    }

    public function test_profanity_and_evasions_are_caught(): void
    {
        $this->seed(BannedWordSeeder::class);

        foreach (self::PROFANE as $text) {
            $this->assertTrue(WordFilter::matchesAny($text), "Yakalanmadı: {$text}");
        }

        // Ağır küfür engellenir, genel küfür yıldızlanır
        $this->assertTrue(WordFilter::blocks('ananı sikeyim'));
        $this->assertFalse(WordFilter::blocks('aptal'));
        $this->assertSame('**** this', WordFilter::mask('fuck this'));
    }
}
