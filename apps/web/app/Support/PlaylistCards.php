<?php

namespace App\Support;

use App\Models\Playlist;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Liste kartlarının verisi (PlaylistCard.vue): Oynatma listeleri ve Siz sayfaları.
 * Kart: {id, title, videos_count, thumbnail, href, updated_at?}
 */
final class PlaylistCards
{
    /** "Daha sonra izle" ve "Beğendiğim videolar"; görsel en son eklenen videodan */
    public static function builtIn(User $user): array
    {
        $watchLater = $user->watchLater()->whereHas('video', fn ($query) => $query->published());

        return [
            [
                'id' => 'watch-later',
                'title' => __('Daha sonra izle'),
                'videos_count' => (clone $watchLater)->count(),
                'thumbnail' => $watchLater->with('video')->latest()->first()?->video->video_thumbnail,
                'href' => route('playlist.watchLater.index'),
            ],
            [
                'id' => 'liked',
                'title' => __('Beğendiğim videolar'),
                'videos_count' => $user->videoLikes()->count(),
                'thumbnail' => $user->videoLikes()->with('voteable')->latest('updated_at')->first()?->voteable->video_thumbnail,
                'href' => route('playlist.videos.like.index'),
            ],
        ];
    }

    /**
     * Kullanıcının oluşturduğu listeler, son güncellenen başta; görsel ilk eklenen videodan.
     * $publicOnly: kanal sayfasında ziyaretçilere gösterilenler.
     */
    public static function playlists(User $user, ?int $limit = null, bool $publicOnly = false): Collection
    {
        return $user->playlists()
            ->when($publicOnly, fn ($query) => $query->where('is_public', true))
            ->withCardData()
            ->latest('updated_at')
            ->when($limit, fn ($query) => $query->limit($limit))
            ->get()
            ->map(self::card(...));
    }

    /** Playlist::withCardData() ile yüklenmiş bir listenin kartı */
    public static function card(Playlist $playlist): array
    {
        return [
            'id' => $playlist->id,
            'title' => $playlist->title,
            'is_public' => $playlist->is_public,
            'videos_count' => $playlist->videos_count,
            'thumbnail' => $playlist->visibleItems->first()?->video->video_thumbnail,
            'updated_at' => $playlist->updated_at->diffForHumans(),
            'href' => route('playlist.show', $playlist),
        ];
    }
}
