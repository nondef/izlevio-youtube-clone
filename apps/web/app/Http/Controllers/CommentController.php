<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Video;
use App\Notifications\CommentReplyNotification;
use App\Notifications\NewCommentNotification;
use App\Rules\NoBannedWords;
use App\Support\CommentFeed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CommentController extends Controller
{
    /** Sonraki sayfalar ve sıralama değişince (ilk sayfa video sayfasıyla gelir) */
    public function index(Request $request, Video $video)
    {
        abort_unless(Gate::allows('view', $video), 404);

        $sort = $request->validate(['sort' => ['nullable', Rule::in(CommentFeed::SORTS)]])['sort'] ?? 'top';

        return CommentFeed::for($video, $sort);
    }

    public function store(Request $request, Video $video)
    {
        // Gizli videoya başkası yorum yazamaz (yoksa sahibine bildirim de giderdi)
        abort_unless(Gate::allows('view', $video), 404);

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:5000', new NoBannedWords],
            // Yalnızca bu videonun görünür ana yorumuna yanıt verilir (arayüz yanıtın yanıtını da
            // ana yoruma bağlar). Gizli yoruma yazılan yanıt kaydedilip görünmez kalırdı.
            'comment_id' => [
                'nullable',
                Rule::exists('comments', 'id')
                    ->where('video_id', $video->id)
                    ->whereNull('comment_id')
                    ->whereNull('hidden_at'),
            ],
        ]);

        $comment = $request->user()->comments()->create([
            'content' => $validated['text'],
            'video_id' => $video->id,
            'comment_id' => $validated['comment_id'] ?? null,
        ]);

        if ($comment->comment_id) {
            $parentAuthor = $comment->parent->user;

            if ($parentAuthor->isNot($request->user())) {
                $parentAuthor->notify(new CommentReplyNotification($comment));
            }
        } else {
            $owner = $video->channel->user;

            if ($owner->isNot($request->user())) {
                $owner->notify(new NewCommentNotification($comment));
            }
        }

        // withoutRelations: bildirim için yüklenen ilişkiler (ör. ana yorumun yazarı) yanıta girmez.
        // Yazardan yalnızca kimlik ve kanal gider; e-posta gibi kişisel alanlar gitmez.
        return $comment->withoutRelations()
            ->load(['user:id', 'user.channel'])
            ->loadCount('replies')
            ->loadVoteSummary();
    }

    public function update(Request $request, Comment $comment)
    {
        $this->authorize('update', $comment);

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000', new NoBannedWords],
        ]);

        $comment->update($validated);

        return $comment->only('id', 'content', 'updated_at');
    }

    /**
     * Ana yorumu en üste sabitler ya da sabitlemeyi kaldırır; videoda tek sabit yorum olur.
     */
    public function pin(Comment $comment)
    {
        $this->authorize('moderate', $comment);
        abort_if($comment->comment_id, 422, 'Yalnızca ana yorumlar sabitlenebilir.');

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
