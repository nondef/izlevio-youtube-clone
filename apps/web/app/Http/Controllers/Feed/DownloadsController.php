<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\Video;
use Illuminate\Http\Request;

class DownloadsController extends Controller
{
    /**
     * İndirilen videolar tarayıcıda tutulur (bkz. useOfflineDownloads.js);
     * sayfa listeyi oradan okur, sunucudan veri gelmez.
     */
    public function index()
    {
        return inertia('Feed/Downloads');
    }

    /**
     * İndirilen videolardan hâlâ yayında olanları döner. Sahibi tarafından silinen
     * ya da gizlenen videolar tarayıcıdan da kaldırılır.
     */
    public function check(Request $request): array
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['string', 'max:26'],
        ])['ids'];

        return [
            'available' => Video::published()->whereKey($ids)->pluck('id'),
        ];
    }
}
