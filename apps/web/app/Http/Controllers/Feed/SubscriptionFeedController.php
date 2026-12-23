<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Subscription;
use App\Models\Video;
use App\Support\WatchProgress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SubscriptionFeedController extends Controller
{
    /**
     * Abonelikler: abone olunan kanalların son videoları ("videos") ya da
     * kanalların kendisi ("channels" görünümü; abonelikleri yönetmek için).
     */
    public function __invoke(Request $request)
    {
        $view = $request->query('view') === 'channels' ? 'channels' : 'videos';

        $channelIds = Subscription::select('channel_id')->where('user_id', $request->user()->id);

        $videos = function () use ($channelIds, $request) {
            $videos = Video::published()
                ->whereIn('channel_id', $channelIds)
                ->with('channel')
                ->latest()
                ->orderByDesc('id')
                ->cursorPaginate(24)
                ->withQueryString();

            WatchProgress::attach($request->user(), $videos->getCollection());

            return $videos;
        };

        if ($request->wantsJson()) {
            return $videos();
        }

        $published = fn (Builder $query) => $query->published();

        return inertia('Feed/Subscriptions', [
            'view' => $view,
            // Son video yükleyen kanal başta; üstteki kanal şeridi ve "Kanallar" görünümü
            'channels' => Channel::whereIn('id', $channelIds)
                ->withCount(['subscriptions', 'videos' => $published])
                ->withMax(['videos as latest_video_at' => $published], 'created_at')
                ->withUserSubscription($request->user())
                ->withCasts(['latest_video_at' => 'datetime'])
                ->orderByDesc('latest_video_at')
                ->get(),
            'videos' => $view === 'videos' ? $videos : null,
        ]);
    }
}
