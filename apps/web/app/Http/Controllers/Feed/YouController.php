<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\Vote;
use App\Models\WatchHistory;
use App\Models\WatchLater;
use App\Support\PlaylistCards;
use App\Support\WatchProgress;
use Illuminate\Http\Request;

class YouController extends Controller
{
    /** Her rafta gösterilen video sayısı; tamamı kendi sayfasında */
    private const SHELF_SIZE = 12;

    /**
     * Siz: geçmiş, listeler, daha sonra izle ve beğenilenlerin özeti.
     * İndirilenler tarayıcıda tutulduğu için sayfa onları kendisi okur.
     */
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $published = fn ($query) => $query->published();

        $history = $user->watchHistory()
            ->visible()
            ->whereHas('video', $published)
            ->with('video.channel')
            ->latest('updated_at')
            ->limit(self::SHELF_SIZE)
            ->get()
            ->map(fn (WatchHistory $item) => $item->video);

        $watchLater = $user->watchLater()->whereHas('video', $published);
        $watchLaterVideos = (clone $watchLater)->with('video.channel')->latest()->limit(self::SHELF_SIZE)->get()
            ->map(fn (WatchLater $item) => $item->video);
        $likedVideos = $user->videoLikes()->with('voteable.channel')->latest('updated_at')->limit(self::SHELF_SIZE)->get()
            ->map(fn (Vote $vote) => $vote->voteable);
        $playlists = PlaylistCards::playlists($user);

        WatchProgress::attach($user, [...$history, ...$watchLaterVideos, ...$likedVideos]);

        return inertia('Feed/You', [
            'history' => $history,
            'playlists' => [...PlaylistCards::builtIn($user), ...$playlists],
            'playlistsCount' => $playlists->count(),
            'watchLater' => [
                'total' => $watchLater->count(),
                'videos' => $watchLaterVideos,
            ],
            'liked' => [
                'total' => $user->videoLikes()->count(),
                'videos' => $likedVideos,
            ],
        ]);
    }
}
