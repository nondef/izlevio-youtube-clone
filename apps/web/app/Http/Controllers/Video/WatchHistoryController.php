<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WatchHistoryController extends Controller
{
    /**
     * İzlemeyi oturumdaki kullanıcıya kaydeder (kanalı olmasa da); her kullanıcı bir videoyu
     * yalnızca bir kez görüntülenme olarak sayar.
     */
    public function __invoke(Request $request, Video $video): Response
    {
        // Gizli videonun görüntülenmesi başkası tarafından sayılamaz (şişirilemez)
        abort_unless(Gate::allows('view', $video), 404);

        // Geçmiş duraklatılmışsa kayıt yine tutulur (görüntülenme bir kez sayılsın diye)
        // ama geçmişte görünmez; daha önce görünen bir kayıt da başa taşınmaz
        $paused = $request->user()->watch_history_paused;

        $watchHistory = $video->watchHistory()->firstOrCreate(
            ['user_id' => $request->user()->id],
            ['hidden_at' => $paused ? now() : null],
        );

        if ($watchHistory->wasRecentlyCreated) {
            $video->increment('view_count');
        } elseif (! $paused) {
            // Tekrar izlenen video geçmişin başına çıkar (görüntülenme sayılmaz)
            $watchHistory->forceFill(['hidden_at' => null])->touch();
        }

        return response()->noContent();
    }
}
