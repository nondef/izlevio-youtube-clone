<?php

namespace App\Http\Controllers\Search;

use App\Http\Controllers\Controller;
use App\Http\Requests\Search\SearchRequest;
use App\Support\PlaylistCards;
use App\Support\Search\SearchQuery;
use App\Support\WatchProgress;

/**
 * Arama sonuçları sayfası (/results?q=...). Üst bardaki arama paleti yazarken öneri
 * gösterir (SearchController); Enter'a basınca bu sayfa açılır. Sorgular SearchQuery'dedir.
 */
class SearchResultsController extends Controller
{
    private const PER_PAGE = 20;

    /** "Tümü" sekmesinde videoların üstünde gösterilen kanal sayısı */
    private const CHANNELS_ON_ALL = 3;

    public function __invoke(SearchRequest $request)
    {
        $filters = $request->validated();
        $search = new SearchQuery(SearchQuery::normalize($filters['q'] ?? null));
        $type = $filters['type'] ?? 'all';
        $filters = [...$filters, 'q' => $search->q, 'type' => $type];

        if ($search->isEmpty()) {
            return inertia('Search', ['filters' => $filters, 'videos' => null, 'channels' => [], 'playlists' => null]);
        }

        $videos = in_array($type, ['all', 'videos']) ? function () use ($request, $search, $filters) {
            $videos = $search->videos($filters)->simplePaginate(self::PER_PAGE)->withQueryString();

            WatchProgress::attach($request->user(), $videos->getCollection());

            return $videos;
        } : null;

        $playlists = $type === 'playlists'
            ? fn () => $search->playlists()->simplePaginate(self::PER_PAGE)->withQueryString()->through(PlaylistCards::card(...))
            : null;

        $channels = match ($type) {
            'all' => $search->channels($request->user())->limit(self::CHANNELS_ON_ALL)->get(),
            'channels' => $search->channels($request->user())->simplePaginate(self::PER_PAGE)->withQueryString(),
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
}
