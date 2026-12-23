<script setup>
    import {computed} from "vue";
    import {Link, router} from "@inertiajs/vue3";
    import {ArrowRight, Clapperboard, Eye, MessageSquare, ThumbsUp, Upload, Users} from "@lucide/vue";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import StatCard from "@Components/Studio/StatCard.vue";
    import ViewsChart from "@Components/Studio/ViewsChart.vue";
    import PeriodSelect from "@Components/Studio/PeriodSelect.vue";
    import VisibilityBadge from "@Components/Studio/VisibilityBadge.vue";
    import VideoThumbnail from "@Components/Studio/VideoThumbnail.vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import {formatCompactNumber} from "@Utils/format.js";
    import {useLiveVideoList} from "@Composables/useLiveVideoList.js";
    import {intlLocale, t, tc} from "@Utils/i18n.js";

    const props = defineProps({
        channel: Object,
        stats: Object,
        periodDays: Number,
        periods: Array,
        series: Array,
        recentVideos: Array,
        recentComments: Array,
    })

    // Yeni yüklenen video hemen, hazır olunca da güncel haliyle listelenir
    useLiveVideoList(['recentVideos', 'stats'], {events: ['uploaded', 'ready', 'deleted']})

    // Dönem değişince yalnızca istatistikler ve grafik yeniden gelir
    const changePeriod = period => router.get(
        route('channel-dashboard.index', {channel: props.channel.id}),
        period === 28 ? {} : {period},
        {only: ['stats', 'series', 'periodDays'], preserveState: true, preserveScroll: true, replace: true},
    )

    const periodLabel = computed(() => props.periodDays === 365 ? t('son 1 yılda') : tc('son :count günde', props.periodDays))

    const number = new Intl.NumberFormat(intlLocale)
    const signed = value => value > 0 ? `+${number.format(value)}` : number.format(value)

    const greeting = computed(() => {
        const hour = new Date().getHours()
        return hour < 6 ? t('İyi geceler') : hour < 12 ? t('Günaydın') : hour < 18 ? t('İyi günler') : t('İyi akşamlar')
    })
</script>

<template>
<ChannelDashboard :head-title="$t('Genel bakış')" :title="`${greeting}, ${channel.name}`"
                  :description="$t('Kanalınızın son durumuna hızlı bir bakış.')">
    <template #actions>
        <Button variant="outline" :href="route('channel-dashboard.videos.index', {channel: channel.id})">
            <Clapperboard class="size-4"/> {{ $t('İçeriği yönet') }}
        </Button>
        <Button :href="route('channel-dashboard.video.upload.index', {channel: channel.id})">
            <Upload class="size-4"/> {{ $t('Video yükle') }}
        </Button>
    </template>

    <!-- Metrikler -->
    <div class="stagger grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <StatCard :label="$t('Toplam görüntülenme')" :value="number.format(stats.views)" :icon="Eye"
                  :hint="`${signed(stats.views_period)} ${periodLabel}`" :change="stats.views_change"/>
        <StatCard :label="$t('Aboneler')" :value="number.format(stats.subscribers)" :icon="Users"
                  :hint="`${signed(stats.subscribers_period)} ${periodLabel}`" :change="stats.subscribers_change"/>
        <StatCard :label="$t('Videolar')" :value="number.format(stats.videos)" :icon="Clapperboard"
                  :hint="$t(':count herkese açık', {count: stats.published_videos})"/>
        <StatCard :label="$t('Beğeniler')" :value="number.format(stats.likes)" :icon="ThumbsUp"
                  :hint="`${$tc(':count yorum', stats.comments, {count: number.format(stats.comments)})} · ${signed(stats.comments_period)} ${periodLabel}`"/>
    </div>

    <!-- Grafik -->
    <section class="mt-6 rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6" aria-labelledby="chart-title">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2 id="chart-title" class="font-semibold">{{ $t('Görüntülenmeler') }}</h2>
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

    <div class="stagger mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
        <!-- Son videolar -->
        <section class="rounded-2xl border border-line bg-surface shadow-card lg:col-span-3" aria-labelledby="recent-videos-title">
            <div class="flex items-center justify-between px-5 pt-5 sm:px-6">
                <h2 id="recent-videos-title" class="font-semibold">{{ $t('Son videolar') }}</h2>
                <Link :href="route('channel-dashboard.videos.index', {channel: channel.id})"
                      class="inline-flex items-center gap-1 text-sm font-medium text-fg-muted hover:text-fg">
                    {{ $t('Tümü') }} <ArrowRight class="size-4"/>
                </Link>
            </div>

            <div v-if="recentVideos.length === 0" class="px-6 py-14 text-center">
                <p class="font-medium">{{ $t('Henüz video yüklemediniz') }}</p>
                <p class="mt-1 text-sm text-fg-muted">{{ $t('İlk videonuzu yükleyin, istatistikler burada görünsün.') }}</p>
                <Button class="mt-5" size="sm" :href="route('channel-dashboard.video.upload.index', {channel: channel.id})">
                    <Upload class="size-4"/> {{ $t('Video yükle') }}
                </Button>
            </div>

            <ul v-else class="stagger mt-3 divide-y divide-line">
                <li v-for="video in recentVideos" :key="video.id">
                    <!-- Genel bakıştan videonun analizine; düzenleme analiz sayfasından -->
                    <Link :href="route('channel-dashboard.videos.analytics', {video: video.id})"
                          class="flex items-center gap-4 px-5 py-3 transition-colors hover:bg-muted/60 sm:px-6">
                        <VideoThumbnail :src="video.video_thumbnail" :status="video.transcode_status" icon-class="size-4"
                                        class="aspect-video w-24 shrink-0 rounded-lg"/>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ video.title }}</p>
                            <div class="mt-1 flex items-center gap-2">
                                <VisibilityBadge :video="video"/>
                                <span class="text-xs text-fg-muted">{{ video.video_created_at }}</span>
                            </div>
                        </div>
                        <dl class="hidden shrink-0 grid-cols-2 gap-x-6 text-right text-sm sm:grid">
                            <div>
                                <dt class="sr-only">{{ $t('Görüntülenme') }}</dt>
                                <dd class="flex items-center justify-end gap-1.5 tabular-nums"><Eye class="size-3.5 text-fg-subtle"/>{{ formatCompactNumber(video.view_count) }}</dd>
                            </div>
                            <div>
                                <dt class="sr-only">{{ $t('Beğeni') }}</dt>
                                <dd class="flex items-center justify-end gap-1.5 tabular-nums"><ThumbsUp class="size-3.5 text-fg-subtle"/>{{ formatCompactNumber(video.up_votes_count) }}</dd>
                            </div>
                        </dl>
                    </Link>
                </li>
            </ul>
        </section>

        <!-- Son yorumlar -->
        <section class="rounded-2xl border border-line bg-surface shadow-card lg:col-span-2" aria-labelledby="recent-comments-title">
            <div class="flex items-center justify-between px-5 pt-5 sm:px-6">
                <h2 id="recent-comments-title" class="font-semibold">{{ $t('Son yorumlar') }}</h2>
                <Link :href="route('channel-dashboard.comments.index', {channel: channel.id})"
                      class="inline-flex items-center gap-1 text-sm font-medium text-fg-muted hover:text-fg">
                    {{ $t('Tümü') }} <ArrowRight class="size-4"/>
                </Link>
            </div>

            <div v-if="recentComments.length === 0" class="flex flex-col items-center px-6 py-14 text-center text-fg-muted">
                <MessageSquare class="size-6"/>
                <p class="mt-2 text-sm">{{ $t('Videolarınıza henüz yorum yapılmadı.') }}</p>
            </div>

            <ul v-else class="stagger mt-3 divide-y divide-line">
                <li v-for="comment in recentComments" :key="comment.id">
                    <Link :href="route('view', {v: comment.video_id})" class="flex gap-3 px-5 py-3 transition-colors hover:bg-muted/60 sm:px-6">
                        <Avatar :src="comment.user?.channel?.channel_photo_url" :name="comment.user?.channel?.name ?? ''" size="sm"/>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-fg-muted">
                                <span class="font-semibold text-fg">@{{ comment.user?.channel?.identifier }}</span>
                                · {{ comment.comment_created_at }}
                            </p>
                            <p class="mt-0.5 line-clamp-2 text-sm">{{ comment.content }}</p>
                            <p class="mt-1 truncate text-xs text-fg-subtle">{{ comment.video?.title }}</p>
                        </div>
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</ChannelDashboard>
</template>
