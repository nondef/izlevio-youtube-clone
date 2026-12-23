<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Comment;
use App\Models\Vote;
use App\Models\Video;
use App\Support\ViewStats;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request, Channel $channel)
    {
        // Dönem seçimi: 7 / 28 / 90 / 365 gün; kartlar önceki eş dönemle karşılaştırılır
        $days = ViewStats::period($request);
        $since = ViewStats::since($days);
        [$previousFrom, $previousTo] = ViewStats::previous($days);

        $videoIds = $channel->videos()->pluck('id');
        $series = ViewStats::series($videoIds, $days);

        $commentsQuery = Comment::query()->whereIn('video_id', $videoIds);
        $countBetween = fn ($query, $from, $to = null) => (clone $query)
            ->where('created_at', '>=', $from)
            ->when($to, fn ($query) => $query->where('created_at', '<', $to))
            ->count();

        $viewsPeriod = $series->sum('views');
        $viewsPrevious = ViewStats::views($videoIds, $previousFrom, $previousTo);
        $subscribersPeriod = $countBetween($channel->subscriptions(), $since);
        $subscribersPrevious = $countBetween($channel->subscriptions(), $previousFrom, $previousTo);
        $commentsPeriod = $countBetween($commentsQuery, $since);
        $commentsPrevious = $countBetween($commentsQuery, $previousFrom, $previousTo);

        return inertia('ChannelDashboard/Home', [
            'channel' => $channel->only('id', 'name', 'identifier', 'channel_photo_url'),
            'stats' => [
                'views' => (int) $channel->videos()->sum('view_count'),
                'views_period' => $viewsPeriod,
                'views_change' => ViewStats::change($viewsPeriod, $viewsPrevious),
                'subscribers' => $channel->subscriptions()->count(),
                'subscribers_period' => $subscribersPeriod,
                'subscribers_change' => ViewStats::change($subscribersPeriod, $subscribersPrevious),
                'videos' => $videoIds->count(),
                'published_videos' => $channel->videos()->where('is_published', true)->count(),
                'comments' => (clone $commentsQuery)->count(),
                'comments_period' => $commentsPeriod,
                'comments_change' => ViewStats::change($commentsPeriod, $commentsPrevious),
                'likes' => Vote::query()
                    ->where('voteable_type', Video::class)
                    ->whereIn('voteable_id', $videoIds)
                    ->where('type', 'up')
                    ->count(),
            ],
            'periodDays' => $days,
            'periods' => ViewStats::PERIODS,
            'series' => $series,
            'recentVideos' => $channel->videos()
                ->withVoteSummary($request->user())
                ->latest()
                ->limit(5)
                ->with('latestTranscode')
                ->get(['id', 'channel_id', 'title', 'thumbnail', 'view_count', 'duration', 'is_published', 'playable_at', 'blocked_at', 'created_at'])
                ->each->append(Video::TRANSCODE_ATTRIBUTES),
            'recentComments' => (clone $commentsQuery)
                ->where('user_id', '!=', $channel->user_id)
                ->with(['user:id', 'user.channel', 'video:id,title,thumbnail'])
                ->latest()
                ->limit(6)
                ->get(),
        ]);
    }
}
