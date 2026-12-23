<?php

namespace App\Support;

use App\Models\Channel;
use App\Models\Video;
use App\Models\WatchHistory;

/** Kanal sayfasında yalnızca sahibine gösterilen kısa özet */
final class ChannelStats
{
    /** Özetin kapsadığı gün sayısı (kanal panelindekiyle aynı) */
    public const int DAYS = 28;

    /**
     * Son 28 gün: görüntülenme (her izleme kaydı bir görüntülenme), yeni aboneler ve en çok
     * izlenen video. Ayrıntılı istatistikler kanal panelinde.
     */
    public static function recent(Channel $channel): array
    {
        $since = now()->subDays(self::DAYS - 1)->startOfDay();
        $views = WatchHistory::query()
            ->whereIn('video_id', $channel->videos()->select('id'))
            ->where('created_at', '>=', $since);

        $top = (clone $views)
            ->selectRaw('video_id, COUNT(*) as views')
            ->groupBy('video_id')
            ->orderByDesc('views')
            ->first();
        $topVideo = $top ? Video::find($top->video_id) : null;

        return [
            'days' => self::DAYS,
            'views' => $views->count(),
            'subscribers' => $channel->subscriptions()->where('created_at', '>=', $since)->count(),
            'topVideo' => $topVideo ? [
                ...$topVideo->only('id', 'title', 'video_thumbnail'),
                'views' => (int) $top->views,
            ] : null,
        ];
    }
}
