<?php

namespace App\Http\Controllers;

use App\Enums\VideoCategory;
use App\Models\Channel;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\Video;
use App\Models\WatchHistory;
use App\Support\HomeShelves;
use App\Support\WatchProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    /**
     * Filtre çipleri. Kanal, kategori ve etiket ayrıca seçilir:
     * ?channel=identifier, ?category=music, ?tag=laravel
     */
    private const array FILTERS = ['all', 'subscriptions', 'unwatched', 'today', 'week', 'popular'];

    public function __invoke(Request $request)
    {
        $user = $request->user();
        $channelIdentifier = $request->query('channel');
        $category = is_string($request->query('category')) ? VideoCategory::tryFrom($request->query('category')) : null;
        $tag = is_string($request->query('tag')) ? Tag::where('slug', $request->query('tag'))->first() : null;
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';

        // Giriş gerektiren filtreler misafirde "Tümü"ne düşer; kategori ya da etiket seçiliyse diğer filtreler uygulanmaz
        if (($filter === 'subscriptions' && ! $user) || ($filter === 'unwatched' && ! $user) || $category || $tag) {
            $filter = 'all';
        }

        $videos = Video::published()
            ->with('channel')
            ->when($channelIdentifier, fn ($query) => $query->whereHas('channel', fn ($query) => $query->where('identifier', $channelIdentifier)))
            ->when($category, fn ($query) => $query->where('category', $category))
            ->when($tag, fn ($query) => $query->whereIn('id', DB::table('tag_video')->select('video_id')->where('tag_id', $tag->id)))
            ->when($filter === 'subscriptions', fn ($query) => $query->whereIn('channel_id', Subscription::select('channel_id')->where('user_id', $user->id)))
            ->when($filter === 'unwatched', fn ($query) => $query->whereNotIn('id', WatchHistory::select('video_id')->where('user_id', $user->id)))
            ->when($filter === 'today', fn ($query) => $query->where('created_at', '>=', now()->startOfDay()))
            ->when($filter === 'week', fn ($query) => $query->where('created_at', '>=', now()->subWeek()))
            ->when($filter === 'popular', fn ($query) => $query->orderByDesc('view_count'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(20)
            ->withQueryString();

        WatchProgress::attach($user, $videos->getCollection());

        if ($request->wantsJson()) {
            return $videos;
        }

        $selected = match (true) {
            (bool) $channelIdentifier => "channel:{$channelIdentifier}",
            (bool) $tag => "tag:{$tag->slug}",
            (bool) $category => "category:{$category->value}",
            default => $filter,
        };

        return inertia('Home', [
            'videos' => $videos,
            'filter' => $selected,
            // Çip şeridindeki kategoriler: yalnızca yayında videosu olanlar, enum sırasıyla
            'categories' => $this->usedCategories(),
            // Etiket linkinden gelindiyse şeridin başında seçili gösterilir
            'activeTag' => $tag?->only('name', 'slug'),
            // Çip şeridindeki kanallar: en çok abonesi olanlar
            'channels' => Channel::query()
                ->select('id', 'name', 'identifier', 'photo')
                ->whereHas('videos', fn ($query) => $query->published())
                ->withCount('subscriptions')
                ->orderByDesc('subscriptions_count')
                ->limit(8)
                ->get()
                ->map->only('id', 'name', 'identifier', 'channel_photo_url'),
            'shelves' => $user && $selected === 'all' ? HomeShelves::for($user) : null,
        ]);
    }

    private function usedCategories(): array
    {
        // select() Video'nun withCount sütunlarını da atar; distinct yalnızca kategoriye uygulanır
        $used = Video::published()
            ->whereNotNull('category')
            ->select('category')
            ->distinct()
            ->pluck('category');

        return VideoCategory::options(
            array_filter(VideoCategory::cases(), fn (VideoCategory $case) => $used->contains($case))
        );
    }
}
