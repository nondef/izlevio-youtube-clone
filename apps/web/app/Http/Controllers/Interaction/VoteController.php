<?php

namespace App\Http\Controllers\Interaction;

use App\Actions\Votes\CastVote;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VoteController extends Controller
{
    /**
     * Oyu değiştirir ve güncel özeti döner: {up_votes_count, down_votes_count, user_vote}
     */
    public function store(Request $request, CastVote $castVote, string $entityId, string $type)
    {
        $entity = Video::find($entityId) ?? Comment::findOrFail($entityId);

        // Gizli videoya ya da onun yorumlarına başkası oy veremez
        abort_unless(Gate::allows('view', $entity instanceof Video ? $entity : $entity->video), 404);

        return $castVote($request->user(), $entity, $type);
    }
}
