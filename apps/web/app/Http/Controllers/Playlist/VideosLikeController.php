<?php

namespace App\Http\Controllers\Playlist;

use App\Http\Controllers\Controller;
use App\Models\Video;
use App\Models\Vote;
use App\Models\WatchHistory;
use App\Support\WatchProgress;
use Illuminate\Http\Request;

class VideosLikeController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $sort = $request->query('sort') === 'oldest' ? 'oldest' : 'newest';
        $direction = $sort === 'oldest' ? 'asc' : 'desc';

        // Oy türü sonradan "up" yapılmış olabilir; beğenme zamanı updated_at
        $likes = $user->videoLikes()
            ->with('voteable.channel')
            ->orderBy('updated_at', $direction)
            ->orderBy('id', $direction)
            ->cursorPaginate(20)
            ->withQueryString();

        // Kullanıcının izlediği videolar "İzlendi" olarak işaretlenir
        $watched = WatchHistory::watchedVideoIds($user, $likes->getCollection()->pluck('voteable_id'));
        WatchProgress::attach($user, $likes->getCollection()->pluck('voteable'));

        $likes->through(fn (Vote $vote) => [
            'id' => $vote->id,
            'liked_at' => $vote->updated_at->toIso8601String(),
            'watched' => $watched->has($vote->voteable_id),
            'video' => $vote->voteable,
        ]);

        if ($request->wantsJson()) {
            return $likes;
        }

        return inertia('Playlist/VideosLike', [
            'items' => $likes,
            'total' => $user->videoLikes()->count(),
            'sort' => $sort,
        ]);
    }

    /** Beğeniyi geri alır; videoya verilmiş "beğenmedim" oyuna dokunmaz */
    public function destroy(Request $request, Video $video)
    {
        $video->votes()
            ->where('user_id', $request->user()->id)
            ->where('type', 'up')
            ->delete();

        return response()->noContent();
    }

}
