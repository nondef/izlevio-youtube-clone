<?php

namespace App\Support;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\WatchLater;
use Illuminate\Support\Collection;

/** Ana sayfada giriş yapan kullanıcıya ızgaranın üstünde gösterilen raflar */
final class HomeShelves
{
    /** Her raftaki video sayısı */
    private const int SIZE = 12;

    /** @return array{subscriptions: Collection, watchLater: Collection} */
    public static function for(User $user): array
    {
        $shelves = [
            'subscriptions' => Video::published()
                ->whereIn('channel_id', Subscription::select('channel_id')->where('user_id', $user->id))
                ->where('created_at', '>=', now()->subWeeks(2))
                ->with('channel')
                ->latest()
                ->limit(self::SIZE)
                ->get(),
            'watchLater' => $user->watchLater()
                ->whereHas('video', fn ($query) => $query->published())
                ->with('video.channel')
                ->latest()
                ->limit(self::SIZE)
                ->get()
                ->map(fn (WatchLater $item) => $item->video),
        ];

        WatchProgress::attach($user, [...$shelves['subscriptions'], ...$shelves['watchLater']]);

        return $shelves;
    }
}
