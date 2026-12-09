<?php

namespace App\Support;

use App\Models\WatchHistory;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Stüdyo istatistikleri: seçili dönem (7 / 28 / 90 / 365 gün), günlük görüntülenme serisi
 * ve önceki eş uzunluktaki dönemle karşılaştırma. Her izleme kaydı bir görüntülenmedir.
 */
final class ViewStats
{
    public const PERIODS = [7, 28, 90, 365];

    public const DEFAULT_PERIOD = 28;

    public static function period(Request $request): int
    {
        $period = $request->integer('period', self::DEFAULT_PERIOD);

        return in_array($period, self::PERIODS, true) ? $period : self::DEFAULT_PERIOD;
    }

    /** Dönemin ilk günü (bugün dahil $days gün) */
    public static function since(int $days): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays($days - 1)->startOfDay();
    }

    /** Bir önceki eş uzunluktaki dönem: [başlangıç, bitiş) */
    public static function previous(int $days): array
    {
        $since = self::since($days);

        return [$since->subDays($days), $since];
    }

    /**
     * Günlük görüntülenme; boş günler 0 ile doldurulur ki grafik kesintisiz olsun.
     *
     * @param  mixed  $videoIds  video kimlikleri ya da "select id" alt sorgusu
     * @return Collection<int, array{date: string, views: int}>
     */
    public static function series(mixed $videoIds, int $days): Collection
    {
        $since = self::since($days);

        $daily = WatchHistory::query()
            ->whereIn('video_id', $videoIds)
            ->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as views')
            ->groupBy('day')
            ->pluck('views', 'day');

        return collect(CarbonPeriod::create($since, CarbonImmutable::now()->startOfDay()))
            ->map(fn ($day) => [
                'date' => $day->toDateString(),
                'views' => (int) ($daily[$day->toDateString()] ?? 0),
            ])
            ->values();
    }

    public static function views(mixed $videoIds, $from, $to = null): int
    {
        return WatchHistory::query()
            ->whereIn('video_id', $videoIds)
            ->where('created_at', '>=', $from)
            ->when($to, fn ($query) => $query->where('created_at', '<', $to))
            ->count();
    }

    /** Önceki döneme göre yüzde değişim; önceki dönem 0 ise hesaplanamaz (null) */
    public static function change(int $current, int $previous): ?float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null;
    }
}
