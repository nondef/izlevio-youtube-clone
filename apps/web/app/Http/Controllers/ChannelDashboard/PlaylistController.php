<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Playlist;
use App\Support\PlaylistCards;

/**
 * Kanal sahibinin oynatma listeleri. Oluşturma, düzenleme ve silme liste sayfasındaki
 * uçları kullanır (PlaylistsController); burada liste ve görünürlük özetlenir.
 */
class PlaylistController extends Controller
{
    public function index(Channel $channel)
    {
        $playlists = $channel->user->playlists()
            ->withCardData()
            ->latest('updated_at')
            ->get()
            ->map(fn (Playlist $playlist) => [...PlaylistCards::card($playlist), 'description' => $playlist->description]);

        return inertia('ChannelDashboard/Playlists', [
            'channel' => $channel->only('id', 'name', 'identifier'),
            'playlists' => $playlists,
        ]);
    }
}
