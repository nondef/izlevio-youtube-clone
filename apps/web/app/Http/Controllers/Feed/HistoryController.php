<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\WatchHistory;
use App\Support\WatchProgress;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q'));
        $history = $request->user()->watchHistory()
            ->visible()
            ->whereHas('video', function ($query) use ($search) {
                $query->published()
                    ->when($search !== '', fn ($query) => $query->where('title', 'like', "%{$search}%"));
            })
            ->with('video.channel')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->cursorPaginate(20)
            ->withQueryString();

        WatchProgress::attach($request->user(), $history->getCollection()->pluck('video'));

        $history->through(fn (WatchHistory $item) => [
            'id' => $item->id,
            'watched_at' => $item->updated_at->toIso8601String(),
            'video' => $item->video,
        ]);

        if ($request->wantsJson()) {
            return $history;
        }

        return inertia('Feed/History', [
            'history' => $history,
            'filters' => ['q' => $search],
            'paused' => $request->user()->watch_history_paused,
        ]);
    }

    /** Tek bir videoyu geçmişten kaldırır */
    public function destroy(Request $request, WatchHistory $watchHistory)
    {
        abort_unless($watchHistory->user_id === $request->user()->id, 403);

        $watchHistory->update(['hidden_at' => now()]);

        return response()->noContent();
    }

    /** Tüm izleme geçmişini temizler */
    public function clear(Request $request)
    {
        $request->user()->watchHistory()
            ->visible()
            ->update(['hidden_at' => now()]);

        return response()->noContent();
    }
}
