<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Enums\VideoPublished;
use App\Models\Video;
use App\Support\CommentFeed;
use App\Support\PageMeta;
use App\Support\PlaybackQueue;
use App\Support\StartTime;
use App\Support\UpNext;
use App\Support\WatchProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VideoViewController extends Controller
{
    public function __invoke(Request $request)
    {
        return $request->whenFilled(
            'v',
            function (string $id) use ($request) {
                $video = Video::query()
                    ->with(['channel' => fn ($query) => $query->withCount('subscriptions')->withUserSubscription($request->user()), 'tags'])
                    ->withVoteSummary($request->user())
                    ->withCount('comments')
                    ->findOrFail($id);

                // Gizli ya da henüz işlenmemiş video yalnızca sahibine görünür ("Gizli: yalnızca
                // siz görebilirsiniz"). Başkası için video hiç yokmuş gibi davranılır.
                abort_unless(Gate::allows('view', $video), 404);

//                $upNext = Video::query()
//                    ->with('channel')
//                    ->whereKeyNot($video->id)
//                    ->where('processing_percentage', 100)
//                    ->where('is_published', VideoPublished::PUBLISHED)
//                    ->latest()
//                    ->cursorPaginate(12, cursorName: 'next')
//                    ->withQueryString();

                $upNext = UpNext::paginate(
                    $request->user(),
                    $video,
                    max(1, $request->integer('next', 1))
                );

                WatchProgress::attach($request->user(), $upNext->getCollection());

                // "Sıradaki" listesinin sonraki sayfaları (UpNext.vue)
                if ($request->wantsJson()) {
                    return [
                        'allVideo' => $upNext,
                    ];
                }

                // Yorumların ilk sayfası (En iyi yorumlar); sonrakiler ve sıralama
                // değişimi comments.index'ten gelir
                $comments = CommentFeed::for($video, 'top', $request->user());

                $list = $request->query('list');
                $sharedTime = StartTime::parse($request->query('t'), $video->duration);
                $resumeAt = $sharedTime ? null : WatchProgress::resumeAt($request->user(), $video);

                return inertia('Video/Index', [
                    // Liste modu: sağda listenin kuyruğu, video bitince sıradaki
                    'queue' => is_string($list)
                        ? PlaybackQueue::resolve($request->user(), $list, $request->query('sort'), $video)
                        : null,
                    // Kaldığı yerden devam (saniye); ?t= paylaşılan zamandan başlatır
                    'startAt' => $sharedTime ?: $resumeAt,
                    'resumed' => $resumeAt !== null,
                    'video' => $video,
                    'watched' => $request->user()
                        && $video->watchHistory()->where('user_id', $request->user()->id)->exists(),
                    // "Kaydet" butonu: video "Daha sonra izle"de ya da kullanıcının bir listesinde mi?
                    'saved' => $request->user() && (
                        $request->user()->watchLater()->where('video_id', $video->id)->exists()
                        || $request->user()->playlists()->whereHas('items', fn ($query) => $query->where('video_id', $video->id))->exists()
                    ),
                    'allVideo' => $upNext,
                    'comments' => $comments,
                ])->withViewData(PageMeta::forVideo($video)->toViewData());
            },
            fn () => to_route('home')
        );
    }
}
