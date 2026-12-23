<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Comment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kanalın tüm videolarındaki yorumlar tek yerde. Yanıtlama, kalp, sabitleme ve silme
 * video sayfasındaki uçları kullanır (CommentController); burada yalnızca listelenir.
 */
class CommentController extends Controller
{
    public function index(Request $request, Channel $channel)
    {
        $filters = $request->validate([
            // unanswered: kanal sahibinin yanıt vermediği ana yorumlar
            'status' => ['nullable', Rule::in(['all', 'unanswered'])],
            'video' => ['nullable', 'string', 'max:26'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $status = $filters['status'] ?? 'unanswered';
        $owner = $channel->user_id;

        $comments = Comment::query()
            ->whereIn('video_id', $channel->videos()->select('id'))
            // Kanal sahibinin kendi yorumları yönetilecek yorum sayılmaz
            ->where('user_id', '!=', $owner)
            ->when($status === 'unanswered', fn (Builder $query) => $query
                ->whereNull('comment_id')
                ->whereDoesntHave('replies', fn (Builder $query) => $query->where('user_id', $owner)))
            ->when($filters['video'] ?? null, fn (Builder $query, $video) => $query->where('video_id', $video))
            ->when($filters['q'] ?? null, fn (Builder $query, $search) => $query->whereLike('content', '%'.addcslashes($search, '%_\\').'%'))
            ->with(['user:id', 'user.channel', 'video:id,title,thumbnail,duration,channel_id', 'parent:id,content,user_id'])
            ->withCount('replies')
            ->withExists(['replies as answered' => fn (Builder $query) => $query->where('user_id', $owner)])
            ->withVoteSummary($request->user())
            ->latest()
            ->orderByDesc('id')
            ->simplePaginate(20)
            ->withQueryString();

        if ($request->wantsJson()) {
            return $comments;
        }

        return inertia('ChannelDashboard/Comments', [
            'channel' => $channel->only('id', 'name', 'identifier', 'channel_photo_url', 'user_id'),
            'comments' => $comments,
            'filters' => [...$filters, 'status' => $status],
            // Video filtresi için kanalın yorum almış videoları
            'videos' => $channel->videos()->whereHas('comments')->latest()->get(['id', 'title']),
            'unansweredCount' => Comment::query()
                ->whereIn('video_id', $channel->videos()->select('id'))
                ->where('user_id', '!=', $owner)
                ->whereNull('comment_id')
                ->whereDoesntHave('replies', fn (Builder $query) => $query->where('user_id', $owner))
                ->count(),
        ]);
    }
}
