<script setup>
    import {computed} from "vue";
    import {router} from "@inertiajs/vue3";
    import {Clock3, ExternalLink, Eye, ListPlus, MessageSquare, Pencil, ThumbsUp} from "@lucide/vue";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import StatCard from "@Components/Studio/StatCard.vue";
    import ViewsChart from "@Components/Studio/ViewsChart.vue";
    import RetentionChart from "@Components/Studio/RetentionChart.vue";
    import PeriodSelect from "@Components/Studio/PeriodSelect.vue";
    import Button from "@Components/ui/Button.vue";
    import {formatDuration} from "@Utils/format.js";
    import {intlLocale, t, tc} from "@Utils/i18n.js";

    const props = defineProps({
        video: Object,
        channel: Object,
        periodDays: Number,
        periods: Array,
        series: Array,
        // {views, views_period, views_change, likes, dislikes, comments, comments_period, watch_later, playlists}
        stats: Object,
        // {viewers, average, curve} ya da null (konum kaydı yok)
        retention: Object,
    })

    const number = new Intl.NumberFormat(intlLocale)
    const periodLabel = computed(() => props.periodDays === 365 ? t('son 1 yılda') : tc('son :count günde', props.periodDays))

    const changePeriod = period => router.get(
        route('channel-dashboard.videos.analytics', {video: props.video.id}),
        period === 28 ? {} : {period},
        {only: ['stats', 'series', 'periodDays'], preserveState: true, preserveScroll: true, replace: true},
    )

    // Beğeni oranı: oy verenler içinde beğenenler
    const votes = computed(() => props.stats.likes + props.stats.dislikes)
    const likeRatio = computed(() => votes.value ? Math.round(props.stats.likes / votes.value * 100) : null)
</script>

<template>
<ChannelDashboard :head-title="$t('Video analizi')" :title="$t('Video analizi')">
    <template #actions>
        <Button variant="outline" :href="route('channel-dashboard.videos.edit', {video: video.id})">
            <Pencil class="size-4"/> {{ $t('Düzenle') }}
        </Button>
        <a :href="route('view', {v: video.id})" target="_blank" rel="noopener"
           class="inline-flex h-10 items-center gap-2 rounded-full border border-line px-4 text-sm font-medium hover:bg-muted">
            <ExternalLink class="size-4"/> {{ $t('Sitede aç') }}
        </a>
    </template>

    <!-- Video -->
    <div class="flex items-center gap-4 rounded-2xl border border-line bg-surface shadow-card p-4">
        <img :src="video.video_thumbnail" alt="" class="aspect-video w-32 shrink-0 rounded-lg bg-muted object-cover sm:w-40">
        <div class="min-w-0">
            <p class="line-clamp-2 font-semibold">{{ video.title }}</p>
            <p class="mt-1 text-sm text-fg-muted">
                {{ $t(':time yayınlandı', {time: video.video_created_at}) }}<template v-if="video.duration"> · {{ formatDuration(video.duration) }}</template>
            </p>
        </div>
    </div>

    <!-- Metrikler -->
    <div class="stagger mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard :label="$t('Görüntülenme')" :value="number.format(stats.views)" :icon="Eye"
                  :hint="`+${number.format(stats.views_period)} ${periodLabel}`" :change="stats.views_change"/>
        <StatCard :label="$t('Beğeni oranı')" :value="likeRatio === null ? '—' : `%${likeRatio}`" :icon="ThumbsUp"
                  :hint="$t(':likes beğeni · :dislikes beğenmeme', {likes: number.format(stats.likes), dislikes: number.format(stats.dislikes)})"/>
        <StatCard :label="$t('Ortalama izlenme')" :value="retention ? `%${retention.average}` : '—'" :icon="Clock3"
                  :hint="retention ? $tc(':count izleyicinin konumundan', retention.viewers, {count: number.format(retention.viewers)}) : $t('Henüz yeterli veri yok')"/>
        <StatCard :label="$t('Yorumlar')" :value="number.format(stats.comments)" :icon="MessageSquare"
                  :hint="`+${number.format(stats.comments_period)} ${periodLabel}`"/>
    </div>

    <!-- Görüntülenmeler -->
    <section class="mt-6 rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6" aria-labelledby="video-views-title">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 id="video-views-title" class="font-semibold">{{ $t('Görüntülenmeler') }}</h2>
                <p class="text-sm text-fg-muted">
                    <span class="font-semibold text-fg tabular-nums">{{ number.format(stats.views_period) }}</span>
                    {{ $tc('görüntülenme :period, günlük', stats.views_period, {period: periodLabel}) }}
                </p>
            </div>
            <PeriodSelect :model-value="periodDays" :periods="periods" @update:model-value="changePeriod"/>
        </div>
        <div class="mt-6">
            <ViewsChart :series="series"/>
        </div>
    </section>

    <div class="stagger mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <!-- İzleyici eğrisi -->
        <section class="rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6 lg:col-span-2" aria-labelledby="retention-title">
            <h2 id="retention-title" class="font-semibold">{{ $t('İzleyiciler nerede bıraktı?') }}</h2>
            <p class="text-sm text-fg-muted">{{ $t('Videonun her noktasına ulaşan izleyici yüzdesi') }}</p>

            <div v-if="retention" class="mt-6">
                <RetentionChart :curve="retention.curve" :duration="video.duration"/>
                <p class="mt-3 text-xs text-fg-subtle">
                    {{ $tc('Giriş yapmış ve izleme geçmişi açık :count izleyicinin en son kaldığı yere göre, yaklaşık.', retention.viewers, {count: number.format(retention.viewers)}) }}
                </p>
            </div>
            <p v-else class="mt-6 rounded-xl bg-muted p-6 text-center text-sm text-fg-muted">
                {{ $t('Henüz yeterli veri yok. İzleyiciler videoyu izledikçe eğri burada oluşur.') }}
            </p>
        </section>

        <!-- Kaydedilme -->
        <section class="rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6" aria-labelledby="saves-title">
            <h2 id="saves-title" class="font-semibold">{{ $t('Kaydedilme') }}</h2>
            <p class="text-sm text-fg-muted">{{ $t('İzleyicilerin listelerine eklenmesi') }}</p>
            <dl class="mt-5 divide-y divide-line">
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="flex items-center gap-2 text-sm"><Clock3 class="size-4 text-fg-subtle"/> {{ $t('Daha sonra izle') }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ number.format(stats.watch_later) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-3">
                    <dt class="flex items-center gap-2 text-sm"><ListPlus class="size-4 text-fg-subtle"/> {{ $t('Oynatma listeleri') }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ number.format(stats.playlists) }}</dd>
                </div>
            </dl>
        </section>
    </div>
</ChannelDashboard>
</template>
