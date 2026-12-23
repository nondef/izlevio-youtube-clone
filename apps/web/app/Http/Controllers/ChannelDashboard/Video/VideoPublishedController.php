<?php

namespace App\Http\Controllers\ChannelDashboard\Video;

use App\Http\Controllers\Controller;
use App\Models\Video;
use Illuminate\Http\Request;

class VideoPublishedController extends Controller
{
    public function __invoke(Request $request, Video $video)
    {
        // Yönetimce kaldırılan video yeniden yayınlanamaz
        abort_if($video->blocked_at && $request->boolean('is_published'), 422, __('Bu video topluluk kuralları nedeniyle kaldırıldı; yayınlanamaz.'));

        $video->update($request->validate([
            'is_published' => ['required', 'boolean'],
        ]));

        return response()->json($video->only('id', 'is_published'));
    }
}
