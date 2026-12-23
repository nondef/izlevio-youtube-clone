<?php

namespace App\Http\Controllers\Comment;

use App\Actions\Comments\PostComment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comment\CommentFeedRequest;
use App\Http\Requests\Comment\UpdateCommentRequest;
use App\Http\Requests\Comment\StoreCommentRequest;
use App\Models\Comment;
use App\Models\Video;
use App\Support\CommentFeed;
use Illuminate\Support\Facades\DB;

class CommentController extends Controller
{
    /** Sonraki sayfalar ve sıralama değişince (ilk sayfa video sayfasıyla gelir) */
    public function index(CommentFeedRequest $request, Video $video)
    {
        return CommentFeed::for($video, $request->sort(), $request->user());
    }

    /** Görülemeyen videoya yorum yazılamaz (bkz. StoreCommentRequest) */
    public function store(StoreCommentRequest $request, Video $video, PostComment $postComment)
    {
        $comment = $postComment($request->user(), $video, $request->validated('text'), $request->validated('comment_id'));

        // withoutRelations: bildirim için yüklenen ilişkiler (ör. ana yorumun yazarı) yanıta girmez.
        // Yazardan yalnızca kimlik ve kanal gider; e-posta gibi kişisel alanlar gitmez.
        return $comment->withoutRelations()
            ->load(['user:id', 'user.channel'])
            ->loadCount('replies')
            ->loadVoteSummary($request->user());
    }

    public function update(UpdateCommentRequest $request, Comment $comment)
    {
        $comment->update($request->validated());

        return $comment->only('id', 'content', 'updated_at');
    }

    /**
     * Ana yorumu en üste sabitler ya da sabitlemeyi kaldırır; videoda tek sabit yorum olur.
     */
    public function pin(Comment $comment)
    {
        $this->authorize('moderate', $comment);
        abort_if($comment->comment_id, 422, __('Yalnızca ana yorumlar sabitlenebilir.'));

        // toBase(): updated_at değişmesin; yoksa yorum "(düzenlendi)" görünür
        DB::transaction(function () use ($comment) {
            $pinned = $comment->pinned_at === null;

            Comment::where('video_id', $comment->video_id)->whereNotNull('pinned_at')->toBase()->update(['pinned_at' => null]);
            Comment::whereKey($comment->id)->toBase()->update(['pinned_at' => $pinned ? now() : null]);
        });

        return $comment->refresh()->only('id', 'pinned_at');
    }

    /** Video sahibinin kalbi ("♥ Kanal sahibi tarafından") */
    public function heart(Comment $comment)
    {
        $this->authorize('moderate', $comment);

        Comment::whereKey($comment->id)->toBase()->update(['hearted_at' => $comment->hearted_at ? null : now()]);

        return $comment->refresh()->only('id', 'hearted_at');
    }

    public function destroy(Comment $comment)
    {
        $this->authorize('delete', $comment);

        $comment->delete();

        return response()->noContent();
    }
}
