<?php

namespace App\Support;

use App\Models\User;
use App\Models\Video;
use App\Models\WatchHistory;

/**
 * Video kartlarındaki kırmızı ilerleme çubuğu: oturumdaki kullanıcının her videoyu
 * ne kadar izlediği (0–1) videolara "watch_progress" olarak eklenir.
 */
final class WatchProgress
{
    /** Videonun sonuna bu kadar saniye kala bitmiş sayılır */
    public const FINISHED_MARGIN = 10;

    /**
     * @param  iterable<Video|null>  $videos  Video modelleri; null olanlar atlanır
     */
    public static function attach(?User $user, iterable $videos): void
    {
        $videos = collect($videos)->filter();

        if (! $user || $videos->isEmpty()) {
            return;
        }

        $positions = WatchHistory::query()
            ->where('user_id', $user->id)
            ->whereIn('video_id', $videos->pluck('id'))
            ->whereNotNull('position')
            ->pluck('position', 'video_id')
            // ULID'ler farklı harf büyüklüğüyle kayıtlı olabilir
            ->mapWithKeys(fn ($position, $id) => [strtolower($id) => $position]);

        $videos->each(function (Video $video) use ($positions) {
            $position = $positions[strtolower($video->id)] ?? null;

            if ($position && $video->duration) {
                $video->setAttribute('watch_progress', round(min(1, $position / $video->duration), 3));
            }
        });
    }

    /** Video açılınca kaldığı yer; hiç izlenmediyse ya da bittiyse null (baştan başlar) */
    public static function resumeAt(?User $user, Video $video): ?int
    {
        if (! $user) {
            return null;
        }

        $position = WatchHistory::where('user_id', $user->id)->where('video_id', $video->id)->value('position');

        if (! $position || $position < 5 || ($video->duration && $position >= $video->duration - self::FINISHED_MARGIN)) {
            return null;
        }

        return (int) $position;
    }
}
