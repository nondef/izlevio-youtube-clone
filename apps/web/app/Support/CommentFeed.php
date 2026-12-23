<?php

namespace App\Support;

use App\Models\User;
use App\Models\Video;
use Illuminate\Contracts\Pagination\Paginator;

/**
 * Videonun ana yorumları; sabitlenen yorum her sıralamada en üstte.
 *
 * top: beğeni − beğenmeme + yanıt sayısına göre (YouTube'daki "En iyi yorumlar").
 * Bu değer hesaplandığı için imleçle (cursor) sayfalanamaz; sayfa numarası kullanılır.
 * Arada eklenen yorumlar sayfaları kaydırabilir; istemci aynı yorumu iki kez göstermez.
 */
final class CommentFeed
{
    public const SORTS = ['top', 'newest'];

    private const PER_PAGE = 10;

    public static function for(Video $video, string $sort, ?User $viewer): Paginator
    {
        return $video->comments()
            ->reorder()
            ->with(['user:id', 'user.channel'])
            ->withCount('replies')
            ->withVoteSummary($viewer)
            ->orderByRaw('pinned_at is null')
            ->when($sort === 'top', fn ($query) => $query->orderByRaw('(up_votes_count - down_votes_count + replies_count) desc'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE)
            ->withPath(route('comments.index', $video))
            ->appends('sort', $sort);
    }
}
