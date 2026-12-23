<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\Video;
use App\Support\StartTime;
use Illuminate\Http\Request;

class EmbedController extends Controller
{
    /**
     * Başka sitelere yerleştirilen oynatıcı. Yalnızca herkese açık videolar gösterilir;
     * gizli ya da silinmiş videoda çerçevenin içinde "kullanılamıyor" mesajı çıkar.
     */
    public function __invoke(Request $request, string $video)
    {
        $video = Video::with('channel')->find($video);

        if (! $video?->isPublic()) {
            // Hata da çerçevenin içinde görünsün (yoksa genel kural 'çerçeveye alınamaz' der, kullanıcı boş kutu görür)
            return response()->view('embed', ['video' => null], 404)->header('Content-Security-Policy', 'frame-ancestors *');
        }

        return response()
            ->view('embed', [
                'video' => $video,
                'start' => StartTime::parse($request->query('start'), $video->duration),
                'autoplay' => $request->boolean('autoplay'),
            ])
            // Her siteden çerçeveye alınabilir (ileride genel bir X-Frame-Options eklense de bu sayfa açık kalır)
            ->header('Content-Security-Policy', 'frame-ancestors *');
    }
}
