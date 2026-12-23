<?php

namespace App\Support;

use App\Models\Playlist;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Facades\Gate;

/**
 * Liste modu: video bir listeden açılınca (/view?v=...&list=...) sağdaki kuyruk.
 *
 * list: "WL" (Daha sonra izle), "LL" (Beğendiğim videolar) ya da oynatma listesi ULID'i.
 * sort: listenin sayfasındaki sıralamayla aynı ("newest" | "oldest"); verilmezse
 * o listenin varsayılanı. Erişilemeyen liste yok sayılır (null).
 */
final class PlaybackQueue
{
    public const WATCH_LATER = 'WL';

    public const LIKED = 'LL';

    /** Kuyrukta en fazla bu kadar video gösterilir */
    private const LIMIT = 200;

    public static function resolve(?User $user, string $key, ?string $sort, Video $current): ?array
    {
        $list = match (true) {
            $key === self::WATCH_LATER => $user ? self::watchLater($user, $sort) : null,
            $key === self::LIKED => $user ? self::liked($user, $sort) : null,
            default => self::playlist($user, $key, $sort),
        };

        if (! $list) {
            return null;
        }

        [$meta, $query, $toVideo] = $list;

        $videos = $query->limit(self::LIMIT)->get()->map($toVideo)->filter()->values();
        WatchProgress::attach($user, $videos);

        $index = $videos->search(fn (Video $video) => strcasecmp($video->id, $current->id) === 0);

        return [
            ...$meta,
            'key' => $key,
            'sort' => $sort,
            'index' => $index === false ? null : $index,
            'items' => $videos->map(fn (Video $video) => [
                ...$video->only('id', 'title', 'video_thumbnail', 'duration'),
                'channel' => $video->channel?->name,
                'watch_progress' => $video->watch_progress,
            ]),
        ];
    }

    private static function watchLater(User $user, ?string $sort): array
    {
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $query = $user->watchLater()->whereHas('video', fn ($query) => $query->published());

        return [
            ['title' => __('Daha sonra izle'), 'owner' => self::ownerName($user), 'total' => (clone $query)->count(), 'href' => route('playlist.watchLater.index')],
            $query->with('video.channel')->orderBy('created_at', $direction)->orderBy('id', $direction),
            fn ($item) => $item->video,
        ];
    }

    private static function liked(User $user, ?string $sort): array
    {
        $direction = $sort === 'oldest' ? 'asc' : 'desc';

        return [
            ['title' => __('Beğendiğim videolar'), 'owner' => self::ownerName($user), 'total' => $user->videoLikes()->count(), 'href' => route('playlist.videos.like.index')],
            $user->videoLikes()->with('voteable.channel')->orderBy('updated_at', $direction)->orderBy('id', $direction),
            fn ($vote) => $vote->voteable,
        ];
    }

    private static function playlist(?User $user, string $id, ?string $sort): ?array
    {
        $playlist = Playlist::find($id);

        if (! $playlist || ! Gate::forUser($user)->allows('view', $playlist)) {
            return null;
        }

        // Oynatma listelerinde varsayılan eklenme sırası
        $direction = $sort === 'newest' ? 'desc' : 'asc';

        return [
            ['title' => $playlist->title, 'owner' => self::ownerName($playlist->user), 'total' => $playlist->visibleItems()->count(), 'href' => route('playlist.show', $playlist)],
            $playlist->visibleItems()->with('video.channel')->orderBy('created_at', $direction)->orderBy('id', $direction),
            fn ($item) => $item->video,
        ];
    }

    private static function ownerName(User $user): string
    {
        return $user->channel?->name ?? $user->name;
    }
}
