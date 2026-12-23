<?php

namespace App\Http\Controllers\ChannelDashboard\Video;

use App\Http\Controllers\Controller;
use App\Models\PlaylistItem;
use App\Models\Video;
use App\Models\WatchHistory;
use App\Models\WatchLater;
use App\Support\ViewStats;
use Illuminate\Http\Request;

/**
 * Tek bir videonun analizi. İzlenme oranı ve "izleyiciler nerede bıraktı" eğrisi,
 * kaldığı yerden devam için tutulan son konumlardan hesaplanır: yalnızca giriş yapmış
 * ve geçmişi açık izleyicileri kapsar, her izleyicinin son konumu sayılır (yaklaşık).
 */
class VideoAnalyticsController extends Controller
{
    /** İzleyici eğrisi: videonun %0, %5, ..., %100'ü */
    private const RETENTION_STEP = 5;

    public function __invoke(Request $request, Video $video)
    {
        $days = ViewStats::period($request);
        $since = ViewStats::since($days);
        [$previousFrom, $previousTo] = ViewStats::previous($days);
        $ids = [$video->id];

        $series = ViewStats::series($ids, $days);
        $viewsPeriod = $series->sum('views');

        $video->loadVoteSummary($request->user())->loadCount('comments');

        return inertia('ChannelDashboard/Videos/Analytics', [
            'video' => $video->only('id', 'title', 'video_thumbnail', 'duration', 'view_count', 'is_published', 'created_at', 'video_created_at'),
            'channel' => $video->channel->only('id', 'name', 'identifier'),
            'periodDays' => $days,
            'periods' => ViewStats::PERIODS,
            'series' => $series,
            'stats' => [
                'views' => (int) $video->view_count,
                'views_period' => $viewsPeriod,
                'views_change' => ViewStats::change($viewsPeriod, ViewStats::views($ids, $previousFrom, $previousTo)),
                'likes' => $video->up_votes_count,
                'dislikes' => $video->down_votes_count,
                'comments' => $video->comments_count,
                'comments_period' => $video->comments()->reorder()->where('created_at', '>=', $since)->count(),
                'watch_later' => WatchLater::where('video_id', $video->id)->count(),
                'playlists' => PlaylistItem::where('video_id', $video->id)->count(),
            ],
            'retention' => $this->retention($video),
        ]);
    }

    /**
     * Ortalama izlenme oranı ve videonun her %5'lik noktasına ulaşan izleyici payı.
     * Süresi bilinmeyen ya da konum kaydı olmayan videoda null.
     */
    private function retention(Video $video): ?array
    {
        if (! $video->duration) {
            return null;
        }

        $ratios = WatchHistory::query()
            ->where('video_id', $video->id)
            ->whereNotNull('position')
            ->pluck('position')
            ->map(fn ($position) => min(1, $position / $video->duration));

        if ($ratios->isEmpty()) {
            return null;
        }

        return [
            'viewers' => $ratios->count(),
            'average' => round($ratios->avg() * 100, 1),
            'curve' => collect(range(0, 100, self::RETENTION_STEP))->map(fn ($percent) => [
                'percent' => $percent,
                // %0 noktasına herkes ulaşmıştır
                'share' => $percent === 0 ? 100 : round($ratios->filter(fn ($ratio) => $ratio * 100 >= $percent)->count() / $ratios->count() * 100, 1),
            ]),
        ];
    }
}
