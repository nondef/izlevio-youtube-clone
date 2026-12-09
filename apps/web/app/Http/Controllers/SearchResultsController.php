<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Playlist;
use App\Models\Video;
use App\Support\PlaylistCards;
use App\Support\WatchProgress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Arama sonuçları sayfası (/results?q=...). Üst bardaki arama paleti yazarken öneri
 * gösterir (SearchController); Enter'a basınca bu sayfa açılır.
 *
 * Her kelime başlıkta, açıklamada ya da kanal adında geçmeli. "Alaka düzeyi" sıralaması:
 * başlığı aramayla birebir aynı olanlar, sonra aramayla başlayanlar, sonra başlıkta
 * geçenler; her grup kendi içinde görüntülenmeye göre.
 */
class SearchResultsController extends Controller
{
    private const TYPES = ['all', 'videos', 'channels', 'playlists'];

    private const DATES = ['today', 'week', 'month', 'year'];

    private const DURATIONS = ['short', 'medium', 'long'];

    private const SORTS = ['relevance', 'date', 'views'];

    private const PER_PAGE = 20;

    /** "Tümü" sekmesinde videoların üstünde gösterilen kanal sayısı */
    private const CHANNELS_ON_ALL = 3;

    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'date' => ['nullable', Rule::in(self::DATES)],
            'duration' => ['nullable', Rule::in(self::DURATIONS)],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ]);

        $q = trim(preg_replace('/\s+/', ' ', $filters['q'] ?? ''));
        $type = $filters['type'] ?? 'all';
        $filters = [...$filters, 'q' => $q, 'type' => $type];

        // En fazla 6 kelime; LIKE'ın joker karakterleri harfiyen aranır
        $words = collect(explode(' ', $q))->filter()->take(6)->values();
        $terms = $words->map(fn ($word) => self::likePattern($word));

        if ($terms->isEmpty()) {
            return inertia('Search', ['filters' => $filters, 'videos' => null, 'channels' => [], 'playlists' => null]);
        }

        $videos = in_array($type, ['all', 'videos']) ? fn () => $this->videos($request, $words, $q, $filters) : null;
        $playlists = $type === 'playlists' ? fn () => $this->playlists($terms) : null;
        $channels = match ($type) {
            'all' => $this->channels($terms)->limit(self::CHANNELS_ON_ALL)->get(),
            'channels' => $this->channels($terms)->simplePaginate(self::PER_PAGE)->withQueryString(),
            default => [],
        };

        // Sonsuz kaydırma: seçili sekmenin sonraki sayfası
        if ($request->wantsJson()) {
            return match ($type) {
                'channels' => $channels,
                'playlists' => $playlists(),
                default => $videos(),
            };
        }

        return inertia('Search', [
            'filters' => $filters,
            'videos' => $videos,
            'channels' => $channels,
            'playlists' => $playlists,
        ]);
    }

    private function videos(Request $request, $words, string $q, array $filters)
    {
        $sort = $filters['sort'] ?? 'relevance';

        $videos = Video::published()
            ->select('videos.*')
            ->with('channel')
            ->tap(fn (Builder $query) => $words->each(fn (string $word, int $index) => $this->whereVideoMatches($query, $word, $index)))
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
            ->orderByDesc('videos.id')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        WatchProgress::attach($request->user(), $videos->getCollection());

        return $videos;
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

    private function channels($terms): Builder
    {
        return Channel::query()
            ->where(function (Builder $query) use ($terms) {
                foreach ($terms as $term) {
                    $query->where(fn (Builder $query) => $query->whereLike('name', $term)->orWhereLike('identifier', $term));
                }
            })
            ->withCount(['subscriptions', 'videos' => fn (Builder $query) => $query->published()])
            ->withMax(['videos as latest_video_at' => fn (Builder $query) => $query->published()], 'created_at')
            ->withCasts(['latest_video_at' => 'datetime'])
            ->with('userSubscription')
            ->orderByDesc('subscriptions_count');
    }

    /** Yalnızca herkese açık ve en az bir videosu olan listeler */
    private function playlists($terms)
    {
        $playlists = Playlist::query()
            ->where('is_public', true)
            ->whereHas('visibleItems')
            ->where(function (Builder $query) use ($terms) {
                foreach ($terms as $term) {
                    $query->whereLike('title', $term);
                }
            })
            ->withCardData()
            ->latest('updated_at')
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();

        return $playlists->through(PlaylistCards::card(...));
    }
}
