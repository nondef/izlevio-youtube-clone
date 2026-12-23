<script setup>
    import {computed, ref, watch} from "vue";
    import {Link, router} from "@inertiajs/vue3";
    import {useIntersectionObserver} from "@vueuse/core";
    import {Clapperboard, Users} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import NoContent from "@Components/NoContent.vue";
    import VideoLists from "@Components/VideoLists.vue";
    import TheLoadingSkeleton from "@Components/TheLoadingSkeleton.vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import SubscriptionRow from "@Components/Subscriptions/SubscriptionRow.vue";
    import SegmentedControl from "@Components/ui/SegmentedControl.vue";
    import {useToast} from "@Composables/useToast.js";
    import {mergeById} from "@Utils/array.js";
    import {useLiveVideoList} from "@Composables/useLiveVideoList.js";
    import {t, tc} from "@Utils/i18n.js";

    const props = defineProps({
        view: String,
        channels: Array,
        videos: Object,
    })

    const toast = useToast()

    const views = [
        {value: 'videos', label: t('Son videolar'), icon: Clapperboard},
        {value: 'channels', label: t('Kanallar'), icon: Users},
    ]

    const changeView = view => view !== props.view && router.get(
        route('feed.subscriptions.index'),
        view === 'videos' ? {} : {view},
        {preserveScroll: false, preserveState: true, replace: true},
    )

    // Son 3 günde video yükleyen kanallar şeritte işaretlenir
    const isFresh = channel => channel.latest_video_at
        && Date.now() - new Date(channel.latest_video_at) < 3 * 86_400_000

    // ---- Videolar ----

    const videos = ref(props.videos)
    const loading = ref(false)
    const sentinel = ref(null)

    // Abone olunan kanal video yayınlayınca liste kendiliğinden güncellenir
    useLiveVideoList(['videos', 'channels'], {publicUpdates: true})
    watch(() => props.videos, fresh => videos.value = fresh && videos.value && props.view === 'videos'
        ? {...videos.value, data: mergeById(fresh.data, videos.value.data)}
        : fresh)

    const loadMore = async () => {
        if (loading.value || !videos.value?.next_page_url) {
            return
        }

        loading.value = true

        try {
            const {data} = await axios.get(videos.value.next_page_url)

            videos.value = {...data, data: mergeById(videos.value.data, data.data)}
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), {rootMargin: '400px'})

    // Bugün, Dün, Bu hafta, Bu ay, Daha eski
    const periodOf = iso => {
        const today = new Date()
        today.setHours(0, 0, 0, 0)
        const days = Math.floor((today - new Date(iso)) / 86_400_000) + 1

        if (days <= 0) return t('Bugün')
        if (days === 1) return t('Dün')
        if (days < 7) return t('Bu hafta')
        if (days < 30) return t('Bu ay')
        return t('Daha eski')
    }

    const groups = computed(() => (videos.value?.data ?? []).reduce((groups, video) => {
        const label = periodOf(video.created_at)
        const last = groups.at(-1)

        last?.label === label ? last.videos.push(video) : groups.push({label, videos: [video]})

        return groups
    }, []))

    // ---- Kanallar ----

    const sort = ref('activity')
    const sortedChannels = computed(() => sort.value === 'name'
        ? [...props.channels].sort((a, b) => a.name.localeCompare(b.name, 'tr'))
        : props.channels)
</script>

<template>
<AppLayout :head-title="$t('Abonelikler')" :card="false" class="px-4 py-6 sm:px-6 lg:px-8">
    <NoContent v-if="channels.length === 0"
               :icon="Users"
               :title="$t('Henüz bir kanala abone değilsiniz')"
               :description="$t('Abone olduğunuz kanalların yeni videoları burada, en yeniden eskiye listelenir.')"
               :link="{text: $t('Kanalları keşfet'), href: route('channels')}"/>

    <div v-else class="mx-auto max-w-[1720px]">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $t('Abonelikler') }}</h1>

            <SegmentedControl :model-value="view" :options="views" :label="$t('Görünüm')" size="sm"
                              @update:model-value="changeView"/>
        </div>

        <!-- Son videolar -->
        <template v-if="view === 'videos'">
            <!-- Kanal şeridi -->
            <nav class="-mx-4 mt-5 overflow-x-auto px-4 pb-2 [scrollbar-width:thin] sm:mx-0 sm:px-0" :aria-label="$t('Abone olunan kanallar')">
                <ul class="stagger flex gap-2">
                    <li v-for="channel in channels" :key="channel.id" class="shrink-0">
                        <Link :href="route('channel.home', {identifier: channel.identifier})"
                              class="group flex w-20 flex-col items-center gap-2 rounded-2xl px-1 py-2 text-center transition-colors hover:bg-muted">
                            <!-- Yeni videosu olan kanalın halkası nabız gibi atar -->
                            <span class="relative rounded-full" :class="isFresh(channel) && 'animate-ring-pulse'">
                                <Avatar :src="channel.channel_photo_url" :name="channel.name" size="lg"
                                        class="transition-transform duration-300 group-hover:scale-110"
                                        :class="isFresh(channel) && 'ring-2 ring-accent ring-offset-2 ring-offset-canvas'"/>
                                <span v-if="isFresh(channel)" class="sr-only">(yeni video)</span>
                            </span>
                            <span class="line-clamp-1 w-full text-xs font-medium">{{ channel.name }}</span>
                        </Link>
                    </li>
                </ul>
            </nav>

            <NoContent v-if="groups.length === 0"
                       :title="$t('Henüz video yok')"
                       :description="$t('Abone olduğunuz kanallar video yayınladığında burada göreceksiniz.')"/>

            <section v-for="group in groups" :key="group.label" class="mt-8" :aria-label="group.label">
                <h2 class="mb-4 text-lg font-semibold">{{ group.label }}</h2>
                <div class="stagger grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-4 gap-y-10">
                    <VideoLists v-for="video in group.videos" :key="video.id" :video="video" show-photo show-channel-name/>
                </div>
            </section>

            <div v-if="loading" class="mt-10 grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-4 gap-y-10">
                <TheLoadingSkeleton v-for="n in 4" :key="`skeleton-${n}`"/>
            </div>

            <div ref="sentinel" aria-hidden="true"></div>
        </template>

        <!-- Kanallar: abonelikleri yönetme -->
        <section v-else class="mx-auto mt-6 max-w-4xl">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-fg-muted">{{ $tc(':count kanala abonesiniz', channels.length) }}</p>
                <label class="flex items-center gap-2 text-sm">
                    <span class="text-fg-muted">{{ $t('Sırala') }}</span>
                    <select v-model="sort" class="h-9 rounded-lg border border-line bg-surface shadow-card pr-8 pl-3 text-sm focus:border-accent focus:ring-3 focus:ring-accent/15">
                        <option value="activity">{{ $t('Son yükleme') }}</option>
                        <option value="name">A-Z</option>
                    </select>
                </label>
            </div>

            <!-- Sıralama değişince liste yeniden sırayla gelir -->
            <ul :key="sort" class="stagger divide-y divide-line">
                <li v-for="channel in sortedChannels" :key="channel.id">
                    <SubscriptionRow :channel="channel"/>
                </li>
            </ul>
        </section>
    </div>
</AppLayout>
</template>
