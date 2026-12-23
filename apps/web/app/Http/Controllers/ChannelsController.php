<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChannelsController extends Controller
{
    private const SORTS = [
        'popular' => ['subscriptions_count', 'desc'],
        'newest' => ['created_at', 'desc'],
        'name' => ['name', 'asc'],
    ];

    /** Öne çıkan rafların kapsadığı gün sayısı ve raf başına kanal */
    private const FEATURED_DAYS = 7;

    private const FEATURED_LIMIT = 10;

    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            // Giriş yapan kullanıcı için: abone olduklarım / olmadıklarım
            'subscribed' => ['nullable', Rule::in(['yes', 'no'])],
        ]);

        $user = $request->user();
        $sort = $filters['sort'] ?? 'popular';
        $subscribed = $user ? ($filters['subscribed'] ?? null) : null;
        [$column, $direction] = self::SORTS[$sort];

        $channels = $this->discoverable($request)
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(
                fn ($query) => $query->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhereLike('identifier', '%'.addcslashes($search, '%_\\').'%')
            ))
            ->when($subscribed, fn ($query) => $query->{$subscribed === 'yes' ? 'whereHas' : 'whereDoesntHave'}(
                'subscriptions', fn ($query) => $query->where('user_id', $user->id)
            ))
            ->with([
                // Kartta gösterilecek son 3 video
                'videos' => fn ($query) => $query->published()->latest()->limit(3),
            ])
            ->orderBy($column, $direction)
            ->orderBy('id')
            ->paginate(18)
            ->withQueryString()
            ->through(fn (Channel $channel) => [
                ...$this->card($channel),
                'recent_videos' => $channel->videos->map->only('id', 'title', 'video_thumbnail', 'duration')->values(),
            ]);

        if ($request->wantsJson()) {
            return $channels;
        }

        // Raflar yalnızca filtresiz keşif görünümünde
        $browsing = empty($filters['q']) && ! $subscribed;

        return inertia('Channels', [
            'channels' => $channels,
            'filters' => ['q' => $filters['q'] ?? '', 'sort' => $sort, 'subscribed' => $subscribed],
            'featured' => $browsing ? $this->featured($request) : null,
        ]);
    }

    /** Oturumdaki kullanıcının kendi kanalı dışındakiler, kart sayılarıyla */
    private function discoverable(Request $request): Builder
    {
        return Channel::query()
            ->when($request->user(), fn ($query, $user) => $query->where('user_id', '!=', $user->id))
            ->withCount(['subscriptions', 'videos' => fn ($query) => $query->published()])
            ->withMax(['videos as latest_video_at' => fn ($query) => $query->published()], 'created_at')
            ->withCasts(['latest_video_at' => 'datetime'])
            ->withUserSubscription($request->user());
    }

    private function card(Channel $channel): array
    {
        return [
            ...$channel->only('id', 'user_id', 'name', 'identifier', 'description', 'channel_photo_url', 'channel_cover_photo_url', 'subscriptions_count', 'videos_count', 'latest_video_at'),
            'user_subscription' => $channel->userSubscription,
        ];
    }

    /**
     * "Bu hafta yükselenler": son 7 günde en çok abone kazananlar.
     * "Yeni video yükleyenler": son 7 günde video yayınlayanlar, en yenisi başta.
     */
    private function featured(Request $request): ?array
    {
        $since = now()->subDays(self::FEATURED_DAYS);

        $newSubscriptions = fn ($query) => $query->where('created_at', '>=', $since);

        // HAVING yerine whereHas: GROUP BY olmadan HAVING'i SQLite reddediyor
        $rising = $this->discoverable($request)
            ->withCount(['subscriptions as new_subscribers' => $newSubscriptions])
            ->whereHas('subscriptions', $newSubscriptions)
            ->orderByDesc('new_subscribers')
            ->orderByDesc('subscriptions_count')
            ->limit(self::FEATURED_LIMIT)
            ->get()
            ->map(fn (Channel $channel) => [...$this->card($channel), 'new_subscribers' => $channel->new_subscribers]);

        $active = $this->discoverable($request)
            ->whereHas('videos', fn ($query) => $query->published()->where('created_at', '>=', $since))
            ->orderByDesc('latest_video_at')
            ->limit(self::FEATURED_LIMIT)
            ->get()
            ->map($this->card(...));

        return $rising->isEmpty() && $active->isEmpty() ? null : ['rising' => $rising, 'active' => $active];
    }
}
