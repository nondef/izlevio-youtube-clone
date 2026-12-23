<?php

namespace App\Http\Controllers\Playlist;

use App\Http\Controllers\Controller;
use App\Models\Video;
use App\Models\WatchHistory;
use App\Models\WatchLater;
use App\Support\WatchProgress;
use Illuminate\Http\Request;

class WatchLaterController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $sort = $request->query('sort') === 'oldest' ? 'oldest' : 'newest';

        $items = $user->watchLater()
            ->whereHas('video', fn ($query) => $query->published())
            ->with('video.channel')
            ->orderBy('created_at', $sort === 'oldest' ? 'asc' : 'desc')
            ->orderBy('id', $sort === 'oldest' ? 'asc' : 'desc')
            ->cursorPaginate(20)
            ->withQueryString();

        // Kullanıcının izlediği videolar "İzlendi" olarak işaretlenir
        $watched = WatchHistory::watchedVideoIds($user, $items->getCollection()->pluck('video_id'));
        WatchProgress::attach($user, $items->getCollection()->pluck('video'));

        $items->through(fn (WatchLater $item) => [
            'id' => $item->id,
            'added_at' => $item->created_at->toIso8601String(),
            'watched' => $watched->has($item->video_id),
            'video' => $item->video,
        ]);

        if ($request->wantsJson()) {
            return $items;
        }

        return inertia('Playlist/WatchLater', [
            'items' => $items,
            'total' => $user->watchLater()->whereHas('video', fn ($query) => $query->published())->count(),
            'sort' => $sort,
        ]);
    }

    /** Videoyu listeye ekler; zaten ekliyse bir şey yapmaz */
    public function store(Request $request, Video $video)
    {
        abort_unless($video->isPublic(), 404);

        $request->user()->watchLater()->firstOrCreate(['video_id' => $video->id]);

        return response()->noContent();
    }

    public function destroy(Request $request, Video $video)
    {
        $request->user()->watchLater()->where('video_id', $video->id)->delete();

        return response()->noContent();
    }

    /** İzlenmiş videoları listeden kaldırır */
    public function clearWatched(Request $request)
    {
        $user = $request->user();

        $removed = $user->watchLater()
            ->whereIn('video_id', WatchHistory::select('video_id')->where('user_id', $user->id))
            ->delete();

        return response()->json(['removed' => $removed]);
    }
}
