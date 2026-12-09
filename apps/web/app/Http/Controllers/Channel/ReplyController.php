<?php

namespace App\Http\Controllers\Channel;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Support\Facades\Gate;

class ReplyController extends Controller
{
    public function __invoke(Comment $comment)
    {
        // Gizli videonun yorumları başkasına (misafir dahil) okunmaz
        abort_unless(Gate::allows('view', $comment->video), 404);

        return $comment->replies()
            ->reorder('created_at')
            ->with(['user:id', 'user.channel'])
            ->withVoteSummary()
            ->cursorPaginate(10);
    }
}
