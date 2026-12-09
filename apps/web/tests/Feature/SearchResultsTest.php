<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Arama sonuçları (/results). Testler SQLite'ta LIKE yolunu çalıştırır; MySQL'deki FULLTEXT yolu
 * aynı sonuçları verecek şekilde yazılmıştır (bkz. SearchResultsController::whereVideoMatches).
 */
class SearchResultsTest extends TestCase
{
    use RefreshDatabase;

    private function titles(string $q): array
    {
        return collect($this->getJson(route('search.results', ['q' => $q, 'type' => 'videos']))->assertOk()->json('data'))
            ->pluck('title')->sort()->values()->all();
    }

    public function test_each_word_must_appear_in_title_description_or_channel_name(): void
    {
        $gezi = Channel::factory()->create(['name' => 'Gezi Kanalı']);
        $mutfak = Channel::factory()->create(['name' => 'Mutfak']);

        Video::factory()->for($gezi)->create(['title' => 'Tatilde İstanbul', 'description' => 'Boğaz']);
        Video::factory()->for($gezi)->create(['title' => 'Kapadokya balon', 'description' => 'tatil planı']);
        Video::factory()->for($mutfak)->create(['title' => 'C++ ile yemek robotu', 'description' => null]);
        Video::factory()->for($gezi)->unpublished()->create(['title' => 'Gizli tatil']);

        // Kelimenin içinde de eşleşir; gizli video çıkmaz
        $this->assertSame(['Kapadokya balon', 'Tatilde İstanbul'], $this->titles('atil'));
        // Bir kelime kanal adında, diğeri başlıkta
        $this->assertSame(['Kapadokya balon'], $this->titles('gezi balon'));
        // Noktalama ve LIKE joker karakterleri harfiyen aranır
        $this->assertSame(['C++ ile yemek robotu'], $this->titles('c++'));
        $this->assertSame([], $this->titles('tat%l'));
    }
}
