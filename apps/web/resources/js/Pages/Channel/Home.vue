<script setup>
    import {onBeforeUnmount, onMounted, ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {useMediaQuery} from "@vueuse/core";
    import {ArrowRight, Clapperboard, EyeOff, LayoutDashboard, Play, Upload} from "@lucide/vue";
    import ChannelLayout from "./Partials/ChannelLayout.vue";
    import VideoLists from "@Components/VideoLists.vue";
    import VideoPreview from "@Components/VideoPreview.vue";
    import Button from "@Components/ui/Button.vue";
    import {formatCompactNumber, formatDuration} from "@Utils/format.js";
    import {useLiveVideoList} from "@Composables/useLiveVideoList.js";

    const props = defineProps({
        channel: Object,
        featured: Object,
        popular: Array,
        latest: Array,
        // Yalnızca kanal sahibine: {days, views, subscribers, topVideo}
        ownerStats: Object,
    })

    // Bu kanalda bir video yayınlanınca ya da kaldırılınca bölümler kendiliğinden güncellenir
    useLiveVideoList(['featured', 'popular', 'latest'], {publicUpdates: true, channelId: props.channel.id})

    // Öne çıkan video, sayfa açıldıktan kısa süre sonra sessizce oynar
    // (yalnızca fareli cihazlarda ve "hareketi azalt" kapalıyken; mobil veriyi harcamasın)
    const canHover = useMediaQuery('(hover: hover) and (pointer: fine)')
    const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')
    const featuredPlaying = ref(false)
    let timer = null

    onMounted(() => timer = setTimeout(() => {
        featuredPlaying.value = !!props.featured?.video_url && canHover.value && !reducedMotion.value
    }, 1200))
    onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
<ChannelLayout :channel="channel" v-slot="{owner}">
    <!-- Boş kanal -->
    <div v-if="!featured" class="flex flex-col items-center rounded-3xl border border-dashed border-line px-6 py-20 text-center">
        <span class="flex size-16 items-center justify-center rounded-2xl bg-accent-soft text-accent"><Clapperboard class="size-8"/></span>
        <template v-if="owner">
            <h2 class="mt-6 text-2xl font-bold tracking-tight">{{ $t('Kanalınız sizi bekliyor') }}</h2>
            <p class="mt-2 max-w-md text-fg-muted">{{ $t('İlk videonuzu yükleyin; yayınladığınız videolar burada izleyicilerle buluşur.') }}</p>
            <Button class="mt-8" :href="route('channel-dashboard.video.upload.index', {channel: channel.id})">
                <Upload class="size-4"/> {{ $t('Video yükle') }}
            </Button>
        </template>
        <template v-else>
            <h2 class="mt-6 text-2xl font-bold tracking-tight">{{ $t('Henüz video yok') }}</h2>
            <p class="mt-2 max-w-md text-fg-muted">{{ $t('Bu kanal henüz video yayınlamadı. Abone olun, ilk videodan haberdar olun.') }}</p>
        </template>
    </div>

    <template v-else>
        <!-- Sahip özeti: ziyaretçiler görmez -->
        <section v-if="ownerStats" class="mb-8 rounded-3xl border border-line bg-surface shadow-card p-5 sm:p-6" aria-labelledby="owner-stats-title">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="owner-stats-title" class="font-bold">{{ $tc('Son :count gün', ownerStats.days) }}</h2>
                    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-fg-muted">
                        <EyeOff class="size-3.5"/> {{ $t('Bu özeti yalnızca siz görürsünüz') }}
                    </p>
                </div>
                <Button variant="secondary" size="sm" :href="route('channel-dashboard.index', {channel: channel.id})">
                    <LayoutDashboard class="size-4"/> {{ $t('Kanal paneli') }}
                </Button>
            </div>

            <dl class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_2fr]">
                <div class="rounded-2xl bg-muted/60 p-4">
                    <dt class="text-sm text-fg-muted">{{ $t('Görüntülenme') }}</dt>
                    <dd class="mt-1 text-3xl font-bold tracking-tight tabular-nums">{{ formatCompactNumber(ownerStats.views) }}</dd>
                </div>
                <div class="rounded-2xl bg-muted/60 p-4">
                    <dt class="text-sm text-fg-muted">{{ $t('Yeni abone') }}</dt>
                    <dd class="mt-1 text-3xl font-bold tracking-tight tabular-nums">{{ formatCompactNumber(ownerStats.subscribers) }}</dd>
                </div>
                <div class="rounded-2xl bg-muted/60 p-4 sm:col-span-2 lg:col-span-1">
                    <dt class="text-sm text-fg-muted">{{ $t('En çok izlenen') }}</dt>
                    <dd v-if="ownerStats.topVideo" class="mt-2">
                        <Link :href="route('view', {v: ownerStats.topVideo.id})" class="group flex items-center gap-3">
                            <img :src="ownerStats.topVideo.video_thumbnail" alt="" class="aspect-video w-24 shrink-0 rounded-lg bg-muted object-cover">
                            <span class="min-w-0">
                                <span class="line-clamp-2 text-sm font-semibold group-hover:text-fg-muted">{{ ownerStats.topVideo.title }}</span>
                                <span class="mt-0.5 block text-xs text-fg-muted tabular-nums">{{ $tc(':count görüntülenme', ownerStats.topVideo.views, {count: formatCompactNumber(ownerStats.topVideo.views)}) }}</span>
                            </span>
                        </Link>
                    </dd>
                    <dd v-else class="mt-2 text-sm text-fg-muted">{{ $t('Bu dönemde izlenme yok.') }}</dd>
                </div>
            </dl>
        </section>

        <!-- Öne çıkan: en son video -->
        <section aria-labelledby="featured-title">
            <Link :href="route('view', {v: featured.id})"
                  class="group grid grid-cols-1 overflow-hidden rounded-3xl border border-line bg-surface shadow-card transition hover:border-muted-strong lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                <div class="relative overflow-hidden bg-muted">
                    <img :src="featured.video_thumbnail" alt="" class="aspect-video size-full object-cover transition duration-500 group-hover:scale-[1.03]">
                    <VideoPreview v-if="featuredPlaying" :key="featured.id" :src="featured.video_url" :duration="featured.duration"/>
                    <span class="absolute inset-0 flex items-center justify-center bg-black/0 transition group-hover:bg-black/25">
                        <span class="flex size-16 scale-90 items-center justify-center rounded-full bg-accent text-accent-fg opacity-0 shadow-2xl transition group-hover:scale-100 group-hover:opacity-100">
                            <Play class="ml-1 size-7 fill-current"/>
                        </span>
                    </span>
                    <span v-if="featured.duration" class="absolute right-3 bottom-3 rounded-md bg-black/80 px-2 py-0.5 text-xs font-semibold text-white tabular-nums">
                        {{ formatDuration(featured.duration) }}
                    </span>
                </div>
                <div class="flex flex-col justify-center p-6 sm:p-8">
                    <p class="text-xs font-semibold tracking-widest text-accent uppercase">{{ $t('Son video') }}</p>
                    <h2 id="featured-title" class="mt-3 text-2xl leading-tight font-bold tracking-tight text-balance sm:text-3xl">
                        {{ featured.title }}
                    </h2>
                    <p class="mt-3 text-sm text-fg-muted">
                        {{ $tc(':count görüntülenme', featured.view_count, {count: formatCompactNumber(featured.view_count)}) }} · {{ featured.video_created_at }}
                    </p>
                    <p v-if="featured.description" class="mt-4 line-clamp-4 text-sm leading-relaxed text-fg-muted whitespace-pre-line">
                        {{ featured.description }}
                    </p>
                    <span class="mt-6 inline-flex items-center gap-2 text-sm font-semibold">
                        {{ $t('Şimdi izle') }} <ArrowRight class="size-4 transition group-hover:translate-x-1"/>
                    </span>
                </div>
            </Link>
        </section>

        <!-- Popüler -->
        <section v-if="popular.length" class="mt-14" aria-labelledby="popular-title">
            <div class="mb-5 flex items-end justify-between gap-4">
                <h2 id="popular-title" class="text-xl font-bold tracking-tight">{{ $t('Popüler') }}</h2>
                <Link :href="route('channel.videos', {identifier: channel.identifier, sort: 'popular'})" preserve-scroll
                      class="inline-flex items-center gap-1 text-sm font-medium text-fg-muted hover:text-fg">
                    {{ $t('Tümü') }} <ArrowRight class="size-4"/>
                </Link>
            </div>
            <div class="stagger -mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-4 scrollbar-thin sm:mx-0 sm:px-0">
                <div v-for="(video, index) in popular" :key="video.id" class="relative w-72 shrink-0 snap-start">
                    <span class="absolute top-2 left-2 z-10 flex size-7 items-center justify-center rounded-full bg-black/75 text-xs font-bold text-white backdrop-blur-sm"
                          :aria-label="$t(':rank. sırada', {rank: index + 1})">
                        {{ index + 1 }}
                    </span>
                    <VideoLists :video="video" preview/>
                </div>
            </div>
        </section>

        <!-- Son yüklenenler -->
        <section v-if="latest.length" class="mt-12" aria-labelledby="latest-title">
            <div class="mb-5 flex items-end justify-between gap-4">
                <h2 id="latest-title" class="text-xl font-bold tracking-tight">{{ $t('Son yüklenenler') }}</h2>
                <Link :href="route('channel.videos', {identifier: channel.identifier})" preserve-scroll
                      class="inline-flex items-center gap-1 text-sm font-medium text-fg-muted hover:text-fg">
                    {{ $t('Tüm videolar') }} <ArrowRight class="size-4"/>
                </Link>
            </div>
            <div class="stagger grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-4 gap-y-10">
                <VideoLists v-for="video in latest" :key="video.id" :video="video" preview/>
            </div>
        </section>
    </template>
</ChannelLayout>
</template>
