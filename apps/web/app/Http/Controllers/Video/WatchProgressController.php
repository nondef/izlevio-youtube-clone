<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WatchProgressController extends Controller
{
    /**
     * Oynatıcı birkaç saniyede bir ve sayfadan çıkarken konumu gönderir.
     * Kayıt, izleme sayıldığında (WatchHistoryController) oluşur; burada yalnızca güncellenir.
     * Geçmiş duraklatılmışsa konum tutulmaz.
     */
    public function __invoke(Request $request, Video $video): Response
    {
        $data = $request->validate([
            'position' => ['required', 'integer', 'min:0', 'max:86400'],
        ]);

        $user = $request->user();

        if (! $user->watch_history_paused) {
            $video->watchHistory()
                ->where('user_id', $user->id)
                // updated_at da güncellenir: geçmiş "son izlenen"e göre sıralanır
                ->update(['position' => min($data['position'], $video->duration ?: $data['position']), 'updated_at' => now()]);
        }

        return response()->noContent();
    }
}
