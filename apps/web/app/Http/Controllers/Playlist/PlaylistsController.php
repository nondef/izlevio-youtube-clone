<?php

namespace App\Http\Controllers\Playlist;

use App\Http\Controllers\Controller;
use App\Http\Requests\Playlist\PlaylistRequest;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Video;
use App\Models\WatchHistory;
use App\Support\PlaylistCards;
use App\Support\WatchProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PlaylistsController extends Controller
{
    /** Kullanıcının tüm listeleri: önce hazır listeler, sonra kendi oluşturdukları */
    public function index(Request $request)
    {
        return inertia('Feed/Playlists', [
            'builtIn' => PlaylistCards::builtIn($request->user()),
            'playlists' => PlaylistCards::playlists($request->user()),
        ]);
    }

    /** Herkese açık liste misafire de açılır; gizli liste başkasına hiç yokmuş gibi görünür */
    public function show(Request $request, Playlist $playlist)
    {
        abort_unless(Gate::allows('view', $playlist), 404);

        // Varsayılan sıra eklenme sırası (ilk eklenen en üstte)
        $sort = $request->query('sort') === 'newest' ? 'newest' : 'oldest';
        $direction = $sort === 'oldest' ? 'asc' : 'desc';

        $items = $playlist->visibleItems()
            ->with('video.channel')
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->cursorPaginate(20)
            ->withQueryString();

        $watched = WatchHistory::watchedVideoIds($request->user(), $items->getCollection()->pluck('video_id'));
        WatchProgress::attach($request->user(), $items->getCollection()->pluck('video'));

        $items->through(fn (PlaylistItem $item) => [
            'id' => $item->id,
            'added_at' => $item->created_at->toIso8601String(),
            'watched' => $watched->has($item->video_id),
            'video' => $item->video,
        ]);

        if ($request->wantsJson()) {
            return $items;
        }

        return inertia('Playlist/Show', [
            'playlist' => [
                ...$playlist->only('id', 'title', 'description', 'is_public'),
                // Ziyaretçiye listenin kimin olduğu gösterilir
                'owner' => [
                    'name' => $playlist->user->channel?->name ?? $playlist->user->name,
                    'identifier' => $playlist->user->channel?->identifier,
                ],
            ],
            'canManage' => (bool) $request->user()?->can('manage', $playlist),
            'items' => $items,
            'total' => $playlist->visibleItems()->count(),
            'sort' => $sort,
        ]);
    }

    /** Yeni liste oluşturur; video_id verilirse video da listeye eklenir (Kaydet penceresi) */
    public function store(PlaylistRequest $request)
    {
        $playlist = $request->user()->playlists()->create($request->safe()->except('video_id'));

        if ($video = Video::published()->find($request->validated('video_id'))) {
            $playlist->items()->create(['video_id' => $video->id]);
        }

        return response()->json($playlist->only('id', 'title', 'description', 'is_public'), 201);
    }

    /** Başkasının listesi 404 (bkz. PlaylistRequest) */
    public function update(PlaylistRequest $request, Playlist $playlist)
    {
        $playlist->update($request->safe()->except('video_id'));

        return response()->json($playlist->only('id', 'title', 'description', 'is_public'));
    }

    public function destroy(Request $request, Playlist $playlist)
    {
        abort_unless($request->user()->can('manage', $playlist), 404);

        $playlist->delete();

        return response()->noContent();
    }
}
