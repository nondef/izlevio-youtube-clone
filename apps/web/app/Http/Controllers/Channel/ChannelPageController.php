<?php

namespace App\Http\Controllers\Channel;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\User;
use App\Support\ChannelStats;
use App\Support\PageMeta;
use App\Support\PlaylistCards;
use App\Support\WatchProgress;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChannelPageController extends Controller
{
    private const SORTS = [
        'latest' => ['created_at', 'desc'],
        'popular' => ['view_count', 'desc'],
        'oldest' => ['created_at', 'asc'],
    ];

    /**
     * Kanalın giriş sayfası: öne çıkan son video, popüler videolar ve son yüklenenler.
     */
    public function home(Request $request, Channel $identifier)
    {
        $videos = $identifier->videos()->published()->with('channel');

        $featured = (clone $videos)->latest()->first();
        $popular = (clone $videos)->when($featured, fn ($query) => $query->whereKeyNot($featured->id))
            ->orderByDesc('view_count')->limit(8)->get();
        $latest = (clone $videos)->when($featured, fn ($query) => $query->whereKeyNot($featured->id))
            ->latest()->limit(8)->get();

        WatchProgress::attach($request->user(), [$featured, ...$popular, ...$latest]);

        return inertia('Channel/Home', [
            'channel' => $this->profile($identifier, $request->user()),
            'featured' => $featured,
            'popular' => $popular,
            'latest' => $latest,
            // Yalnızca kanal sahibine: son 28 günün kısa özeti
            'ownerStats' => $request->user()?->id === $identifier->user_id ? ChannelStats::recent($identifier) : null,
        ])->withViewData(PageMeta::forChannel($identifier)->toViewData());
    }

    public function videos(Request $request, Channel $identifier)
    {
        $data = $request->validate([
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $sort = $data['sort'] ?? 'latest';
        $search = trim($data['q'] ?? '');
        [$column, $direction] = self::SORTS[$sort];

        // Kanal içi arama: yalnızca bu kanalın videolarında, başlığa göre
        $videos = $identifier->videos()
            ->published()
            ->when($search !== '', fn ($query) => $query->whereLike('title', '%'.addcslashes($search, '%_\\').'%'))
            ->with('channel')
            ->orderBy($column, $direction)
            ->orderBy('id')
            ->cursorPaginate(16)
            ->withQueryString();

        WatchProgress::attach($request->user(), $videos->getCollection());

        if ($request->wantsJson()) {
            return $videos;
        }

        return inertia('Channel/Videos', [
            'channel' => $this->profile($identifier, $request->user()),
            'videos' => $videos,
            'sort' => $sort,
            'search' => $search,
        ])->withViewData(PageMeta::forChannel($identifier)->toViewData());
    }

    /** Kanal sahibinin herkese açık oynatma listeleri */
    public function playlists(Request $request, Channel $identifier)
    {
        return inertia('Channel/Playlists', [
            'channel' => $this->profile($identifier, $request->user()),
            'playlists' => PlaylistCards::playlists($identifier->user, publicOnly: true),
        ])->withViewData(PageMeta::forChannel($identifier)->toViewData());
    }

    public function about(Request $request, Channel $identifier)
    {
        return inertia('Channel/About', [
            'channel' => $this->profile($identifier, $request->user()),
        ])->withViewData(PageMeta::forChannel($identifier)->toViewData());
    }

    /**
     * Tüm sekmelerde ortak kanal bilgisi. Sahibin e-postası ya da abone listesi gibi
     * kişisel veriler gönderilmez; yalnızca sayılar ve oturumdaki kullanıcının aboneliği.
     */
    private function profile(Channel $channel, ?User $viewer): array
    {
        $channel->loadCount([
            'subscriptions',
            'videos' => fn ($query) => $query->published(),
        ])->loadUserSubscription($viewer);

        return [
            ...$channel->only('id', 'user_id', 'name', 'identifier', 'description', 'channel_photo_url', 'channel_cover_photo_url', 'subscriptions_count', 'videos_count', 'created_at'),
            'user_subscription' => $channel->userSubscription,
            'total_views' => (int) $channel->videos()->published()->sum('view_count'),
        ];
    }
}
