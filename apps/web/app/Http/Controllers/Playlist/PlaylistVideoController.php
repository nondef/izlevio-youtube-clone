<?php

namespace App\Http\Controllers\Playlist;

use App\Http\Controllers\Controller;
use App\Models\Playlist;
use App\Models\Video;
use Illuminate\Http\Request;

class PlaylistVideoController extends Controller
{
    /**
     * "Kaydet" penceresi: kullanıcının listeleri ve videonun hangilerinde olduğu.
     */
    public function index(Request $request, Video $video)
    {
        $user = $request->user();

        return [
            'watch_later' => $user->watchLater()->where('video_id', $video->id)->exists(),
            'playlists' => $user->playlists()
                ->select('id', 'title', 'is_public')
                ->withExists(['items as contains' => fn ($query) => $query->where('video_id', $video->id)])
                ->latest('updated_at')
                ->get(),
        ];
    }

    public function store(Request $request, Playlist $playlist, Video $video)
    {
        abort_unless($request->user()->can('manage', $playlist), 404);
        abort_unless($video->isPublic(), 404);

        $playlist->items()->firstOrCreate(['video_id' => $video->id]);

        return response()->noContent();
    }

    public function destroy(Request $request, Playlist $playlist, Video $video)
    {
        abort_unless($request->user()->can('manage', $playlist), 404);

        // Model üzerinden silinir ki listenin "güncellendi" zamanı değişsin
        $playlist->items()->where('video_id', $video->id)->first()?->delete();

        return response()->noContent();
    }
}
