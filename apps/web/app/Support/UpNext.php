<?php

namespace App\Support;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\Vote;
use App\Models\WatchHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * İzleme sayfasındaki "Sıradaki videolar" listesi.
 *
 * 1. Aday havuzu: açık videoyla ortak etiketli, aynı kanal ve kategoriden, abone olunan
 *    kanallardan, kullanıcının ilgi etiketlerinden, popüler ve yeni videolar.
 * 2. Puan: bağlam (açık video) + kişisel ilgi (geçmiş, beğeniler, abonelikler)
 *    + popülerlik + yenilik; sonuna kadar izlenenler geriye düşer.
 * 3. Çeşitlilik: aynı kanaldan art arda gelen videolar küçük bir cezayla aralanır.
 *
 * Sıralama sayfalar arasında kaymasın diye önbelleğe alınır; ilk sayfa her açılışta yeniden hesaplanır.
 * ULID'ler farklı harf büyüklüğüyle kayıtlı olabildiği için PHP tarafındaki karşılaştırmalar küçük harfle yapılır.
 */
final class UpNext
{
    public const PER_PAGE = 12;

    /** Puanlanan en fazla aday */
    private const POOL_SIZE = 200;

    private const CACHE_MINUTES = 30;

    // ---- Puan ağırlıkları ----

    private const W_SAME_CHANNEL = 3.0;
    /** Açık videoyla ortak etiket başına (en fazla MAX_SHARED_TAGS) */
    private const W_SHARED_TAG = 2.0;
    private const MAX_SHARED_TAGS = 3;
    private const W_SAME_CATEGORY = 1.5;
    private const W_SUBSCRIBED = 2.0;
    /** Kullanıcının ilgi etiketleri (0–1 ağırlıkların toplamı, en fazla 2) */
    private const W_INTEREST_TAG = 1.0;
    private const W_INTEREST_CATEGORY = 1.0;
    /** log10(izlenme + 1): 1 B izlenme ≈ 1.8, 100 B ≈ 3 */
    private const W_POPULARITY = 0.6;
    /** Yeni videolar; etkisi FRESHNESS_HALF_LIFE günde yarıya iner */
    private const W_FRESHNESS = 2.0;
    private const FRESHNESS_HALF_LIFE = 30;
    /** Sonuna kadar izlenmiş videolar */
    private const WATCHED_PENALTY = 4.0;
    /** Aynı kanaldan listeye daha önce giren her video için */
    private const CHANNEL_REPEAT_PENALTY = 1.5;
    /** Eşit puanlıların sırası her gün değişsin diye küçük, kararlı bir gürültü */
    private const W_JITTER = 0.5;

    // ---- İlgi sinyalleri ----

    private const HISTORY_LIMIT = 50;
    private const LIKES_LIMIT = 30;
    /** Beğeni, izlemeden daha güçlü bir sinyal */
    private const LIKE_WEIGHT = 2.0;
    private const TOP_INTEREST_TAGS = 10;

    public static function paginate(?User $user, Video $video, int $page): Paginator
    {
        $key = 'up-next:'.($user?->id ?? 'guest').':'.$video->id;

        $ids = $page === 1
            ? tap(self::rank($user, $video), fn ($ids) => Cache::put($key, $ids, now()->addMinutes(self::CACHE_MINUTES)))
            : Cache::remember($key, now()->addMinutes(self::CACHE_MINUTES), fn () => self::rank($user, $video));

        // Bir fazlası, sonraki sayfa olup olmadığını Paginator'a söyler
        $pageIds = array_slice($ids, ($page - 1) * self::PER_PAGE, self::PER_PAGE + 1);
        $order = array_flip(array_map('strtolower', $pageIds));

        // Arada gizlenen ya da silinen videolar sessizce düşer
        $videos = Video::published()
            ->with('channel')
            ->whereIn('id', $pageIds)
            ->get()
            ->sortBy(fn (Video $item) => $order[strtolower($item->id)] ?? PHP_INT_MAX)
            ->values();

        return (new Paginator($videos, self::PER_PAGE, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'next',
        ]))->withQueryString();
    }

    /**
     * @return array<int, string> Puana göre sıralı video kimlikleri
     */
    private static function rank(?User $user, Video $video): array
    {
        $tagIds = DB::table('tag_video')->where('video_id', $video->id)->pluck('tag_id')->all();
        $subscribed = $user
            ? array_flip(Subscription::where('user_id', $user->id)->pluck('channel_id')->map(fn ($id) => strtolower($id))->all())
            : [];
        [$interestTags, $interestCategories] = self::interests($user);

        $candidates = self::candidates($video, $tagIds, array_keys($subscribed), $interestTags->keys()->take(self::TOP_INTEREST_TAGS)->all());

        if ($candidates->isEmpty()) {
            return [];
        }

        $candidateTags = DB::table('tag_video')
            ->whereIn('video_id', $candidates->pluck('id'))
            ->get(['video_id', 'tag_id'])
            ->groupBy(fn ($row) => strtolower($row->video_id))
            ->map(fn (Collection $rows) => $rows->pluck('tag_id')->all());

        $finished = self::finishedIds($user, $candidates);
        $seed = ($user?->id ?? 'guest').now()->toDateString();

        $scores = [];
        $channelOf = [];

        foreach ($candidates as $candidate) {
            $id = $candidate->id;
            $tags = $candidateTags[strtolower($id)] ?? [];
            $score = 0.0;

            if (strtolower($candidate->channel_id) === strtolower($video->channel_id)) {
                $score += self::W_SAME_CHANNEL;
            }

            $score += self::W_SHARED_TAG * min(count(array_intersect($tags, $tagIds)), self::MAX_SHARED_TAGS);

            if ($candidate->category && $candidate->category === $video->category) {
                $score += self::W_SAME_CATEGORY;
            }

            if (isset($subscribed[strtolower($candidate->channel_id)])) {
                $score += self::W_SUBSCRIBED;
            }

            $score += self::W_INTEREST_TAG * min(2, collect($tags)->sum(fn ($tag) => $interestTags[$tag] ?? 0));

            if ($candidate->category) {
                $score += self::W_INTEREST_CATEGORY * ($interestCategories[$candidate->category->value] ?? 0);
            }

            $score += self::W_POPULARITY * log10(1 + max(0, $candidate->view_count));
            $score += self::W_FRESHNESS * 0.5 ** ($candidate->created_at->diffInDays(now(), true) / self::FRESHNESS_HALF_LIFE);

            if (isset($finished[strtolower($id)])) {
                $score -= self::WATCHED_PENALTY;
            }

            $score += self::W_JITTER * (crc32($seed.$id) % 1000) / 1000;

            $scores[$id] = $score;
            $channelOf[$id] = strtolower($candidate->channel_id);
        }

        return self::diversify($scores, $channelOf);
    }

    /**
     * Puanlanacak videolar: her kaynaktan sınırlı sayıda, tekrarsız.
     */
    private static function candidates(Video $video, array $tagIds, array $subscribedChannelIds, array $interestTagIds): Collection
    {
        $base = fn () => Video::published()->select('id')->whereKeyNot($video->id);
        $withTags = fn (array $ids) => fn (Builder $query) => $query->whereIn('id', DB::table('tag_video')->select('video_id')->whereIn('tag_id', $ids));

        $ids = collect([
            $tagIds ? $base()->where($withTags($tagIds))->latest()->limit(80)->pluck('id') : [],
            $base()->where('channel_id', $video->channel_id)->latest()->limit(30)->pluck('id'),
            $video->category ? $base()->where('category', $video->category)->latest()->limit(60)->pluck('id') : [],
            $subscribedChannelIds ? $base()->whereIn('channel_id', $subscribedChannelIds)->latest()->limit(60)->pluck('id') : [],
            $interestTagIds ? $base()->where($withTags($interestTagIds))->latest()->limit(60)->pluck('id') : [],
            $base()->where('created_at', '>=', now()->subDays(90))->orderByDesc('view_count')->limit(40)->pluck('id'),
            $base()->latest()->limit(30)->pluck('id'),
        ])->flatten()->unique(fn ($id) => strtolower($id))->take(self::POOL_SIZE);

        // select() Video'nun withCount sütununu da atar; puanlama için gereken sütunlar yeter
        return Video::query()
            ->select('id', 'channel_id', 'category', 'view_count', 'duration', 'created_at')
            ->whereIn('id', $ids)
            ->get();
    }

    /**
     * Kullanıcının son izledikleri ve beğendiklerinden etiket ve kategori ilgisi (0–1, büyükten küçüğe).
     *
     * @return array{0: Collection<string, float>, 1: Collection<string, float>}
     */
    private static function interests(?User $user): array
    {
        if (! $user) {
            return [collect(), collect()];
        }

        $weights = collect();

        WatchHistory::where('user_id', $user->id)->latest()->limit(self::HISTORY_LIMIT)->pluck('video_id')
            ->each(fn ($id) => $weights[strtolower($id)] = ($weights[strtolower($id)] ?? 0) + 1);

        Vote::where('user_id', $user->id)->where('voteable_type', Video::class)->where('type', 'up')
            ->latest()->limit(self::LIKES_LIMIT)->pluck('voteable_id')
            ->each(fn ($id) => $weights[strtolower($id)] = ($weights[strtolower($id)] ?? 0) + self::LIKE_WEIGHT);

        if ($weights->isEmpty()) {
            return [collect(), collect()];
        }

        $tags = DB::table('tag_video')->whereIn('video_id', $weights->keys())->get(['video_id', 'tag_id'])
            ->reduce(function (Collection $carry, $row) use ($weights) {
                $carry[$row->tag_id] = ($carry[$row->tag_id] ?? 0) + ($weights[strtolower($row->video_id)] ?? 0);

                return $carry;
            }, collect());

        $categories = Video::query()->select('id', 'category')->whereIn('id', $weights->keys())->whereNotNull('category')->get()
            ->reduce(function (Collection $carry, Video $video) use ($weights) {
                $carry[$video->category->value] = ($carry[$video->category->value] ?? 0) + ($weights[strtolower($video->id)] ?? 0);

                return $carry;
            }, collect());

        return [self::normalize($tags), self::normalize($categories)];
    }

    /** En yüksek değer 1 olacak şekilde ölçekler, büyükten küçüğe sıralar */
    private static function normalize(Collection $values): Collection
    {
        $max = $values->max();

        return $max ? $values->map(fn ($value) => $value / $max)->sortDesc() : collect();
    }

    /**
     * Kullanıcının sonuna kadar izlediği adaylar. Konumu kayıtlı olmayan eski kayıtlar da izlenmiş sayılır;
     * yarıda bırakılanlar listede kalır (kaldığı yerden devam).
     *
     * @return array<string, true> küçük harfli video_id anahtarlı
     */
    private static function finishedIds(?User $user, Collection $candidates): array
    {
        if (! $user) {
            return [];
        }

        $durations = $candidates->mapWithKeys(fn (Video $video) => [strtolower($video->id) => $video->duration]);

        return WatchHistory::where('user_id', $user->id)
            ->whereIn('video_id', $candidates->pluck('id'))
            ->get(['video_id', 'position'])
            ->filter(fn (WatchHistory $row) => $row->position === null
                || $row->position >= ($durations[strtolower($row->video_id)] ?? 0) - WatchProgress::FINISHED_MARGIN)
            ->mapWithKeys(fn (WatchHistory $row) => [strtolower($row->video_id) => true])
            ->all();
    }

    /**
     * Puan sırasını korurken aynı kanalın art arda dizilmesini önler: her adımda, o kanaldan
     * listeye daha önce girmiş video sayısı kadar ceza alan puanların en yükseği seçilir.
     *
     * @param  array<string, float>  $scores
     * @param  array<string, string>  $channelOf
     * @return array<int, string>
     */
    private static function diversify(array $scores, array $channelOf): array
    {
        $picked = [];
        $perChannel = [];

        while ($scores) {
            $bestId = null;
            $best = -INF;

            foreach ($scores as $id => $score) {
                $adjusted = $score - self::CHANNEL_REPEAT_PENALTY * ($perChannel[$channelOf[$id]] ?? 0);

                if ($adjusted > $best) {
                    [$best, $bestId] = [$adjusted, $id];
                }
            }

            $picked[] = (string) $bestId;
            $perChannel[$channelOf[$bestId]] = ($perChannel[$channelOf[$bestId]] ?? 0) + 1;
            unset($scores[$bestId]);
        }

        return $picked;
    }
}
