<?php

namespace App\Support\Search;

use App\Models\Channel;
use App\Models\Playlist;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Arama sonuçları sayfasının (SearchResultsController) sorguları.
 *
 * Her kelime başlıkta, açıklamada ya da kanal adında geçmeli. "Alaka düzeyi" sıralaması:
 * başlığı aramayla birebir aynı olanlar, sonra aramayla başlayanlar, sonra başlıkta
 * geçenler; her grup kendi içinde görüntülenmeye göre.
 */
final class SearchQuery
{
    /** En fazla bu kadar kelime aranır */
    private const MAX_WORDS = 6;

    /** @var Collection<int, string> aranan kelimeler */
    public readonly Collection $words;

    /** @var Collection<int, string> kelimelerin LIKE desenleri */
    public readonly Collection $terms;

    /** @param  string  $q  boşlukları sadeleştirilmiş arama metni */
    public function __construct(public readonly string $q)
    {
        // LIKE'ın joker karakterleri harfiyen aranır
        $this->words = collect(explode(' ', $q))->filter()->take(self::MAX_WORDS)->values();
        $this->terms = $this->words->map(fn ($word) => self::likePattern($word));
    }

    /** Arama metnini sadeleştirir: baştaki/sondaki ve art arda boşluklar */
    public static function normalize(?string $q): string
    {
        return trim(preg_replace('/\s+/', ' ', $q ?? ''));
    }

    public function isEmpty(): bool
    {
        return $this->terms->isEmpty();
    }

    /** @param  array{date?: ?string, duration?: ?string, sort?: ?string}  $filters */
    public function videos(array $filters): Builder
    {
        $sort = $filters['sort'] ?? 'relevance';
        $q = $this->q;

        return Video::published()
            ->select('videos.*')
            ->with('channel')
            ->tap(fn (Builder $query) => $this->words->each(fn (string $word, int $index) => $this->whereVideoMatches($query, $word, $index)))
            ->when($filters['date'] ?? null, fn (Builder $query, $date) => $query->where('created_at', '>=', match ($date) {
                'today' => now()->startOfDay(),
                'week' => now()->subWeek(),
                'month' => now()->subMonth(),
                'year' => now()->subYear(),
            }))
            ->when($filters['duration'] ?? null, fn (Builder $query, $duration) => match ($duration) {
                'short' => $query->where('duration', '<', 4 * 60),
                'medium' => $query->whereBetween('duration', [4 * 60, 20 * 60]),
                'long' => $query->where('duration', '>', 20 * 60),
            })
            ->when($sort === 'relevance', fn (Builder $query) => $query->orderByRaw(
                'case when title = ? then 0 when title like ? then 1 when title like ? then 2 else 3 end',
                [$q, addcslashes($q, '%_\\').'%', '%'.addcslashes($q, '%_\\').'%'],
            ))
            ->when($sort === 'date', fn (Builder $query) => $query->latest())
            ->orderByDesc('view_count')
            ->orderByDesc('videos.id');
    }

    public function channels(?User $viewer): Builder
    {
        return Channel::query()
            ->where(function (Builder $query) {
                foreach ($this->terms as $term) {
                    $query->where(fn (Builder $query) => $query->whereLike('name', $term)->orWhereLike('identifier', $term));
                }
            })
            ->withCount(['subscriptions', 'videos' => fn (Builder $query) => $query->published()])
            ->withMax(['videos as latest_video_at' => fn (Builder $query) => $query->published()], 'created_at')
            ->withCasts(['latest_video_at' => 'datetime'])
            ->withUserSubscription($viewer)
            ->orderByDesc('subscriptions_count');
    }

    /** Yalnızca herkese açık ve en az bir videosu olan listeler */
    public function playlists(): Builder
    {
        return Playlist::query()
            ->where('is_public', true)
            ->whereHas('visibleItems')
            ->where(function (Builder $query) {
                foreach ($this->terms as $term) {
                    $query->whereLike('title', $term);
                }
            })
            ->withCardData()
            ->latest('updated_at');
    }

    /**
     * Kelime videonun başlığında, açıklamasında ya da kanalının adında geçmeli.
     *
     * MySQL'de başlık ve açıklama FULLTEXT (ngram) dizininden aranır: "%kelime%" LIKE'ı gibi kelimenin
     * içinde de eşleşir (büyük/küçük harf ve aksan farkı gözetmeden) ama tabloyu baştan sona taramaz.
     * MATCH, OR ile başka bir koşula bağlanınca ya da IN (...) alt sorgusunda dizini kullanamaz; bu
     * yüzden eşleşen kimlikler (metin UNION kanal adı) türetilmiş tablo olarak bağlanır.
     *
     * LIKE ile aranır: SQLite (testler), tek harfli kelimeler (ngram ikililerle dizinler) ve harf/rakam
     * dışı karakter içeren kelimeler ("c++", "-tatil"): FULLTEXT noktalamayı yok sayar, LIKE harfiyen arar.
     */
    private function whereVideoMatches(Builder $query, string $word, int $index): void
    {
        $like = self::likePattern($word);
        $channelIds = fn ($query) => $query->select('id')->from('channels')->whereLike('name', $like);

        if ($query->getConnection()->getDriverName() !== 'mysql' || ! preg_match('/^[\p{L}\p{N}]{2,}$/u', $word)) {
            $query->where(fn (Builder $query) => $query
                ->whereLike('videos.title', $like)
                ->orWhereLike('videos.description', $like)
                ->orWhereIn('videos.channel_id', $channelIds));

            return;
        }

        $matches = DB::query()->select('id')->from('videos')
            // Tırnak: kelime bir ifade olarak (ikilileri art arda) aranır
            ->whereFullText(['title', 'description'], '"'.$word.'"', ['mode' => 'boolean'])
            ->union(DB::query()->select('id')->from('videos')->whereIn('channel_id', $channelIds));

        $query->joinSub($matches, "search_{$index}", "search_{$index}.id", '=', 'videos.id');
    }

    private static function likePattern(string $word): string
    {
        return '%'.addcslashes($word, '%_\\').'%';
    }
}
