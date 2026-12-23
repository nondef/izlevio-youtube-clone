<script setup>
    import {ref, watch} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {useIntersectionObserver} from "@vueuse/core";
    import {Clapperboard, SearchX} from "@lucide/vue";
    import ChannelLayout from "./Partials/ChannelLayout.vue";
    import VideoLists from "@Components/VideoLists.vue";
    import TheLoadingSkeleton from "@Components/TheLoadingSkeleton.vue";
    import {useToast} from "@Composables/useToast.js";
    import {mergeById} from "@Utils/array.js";
    import {useLiveVideoList} from "@Composables/useLiveVideoList.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        channel: Object,
        videos: Object,
        sort: String,
        // Kanal içi arama (ChannelLayout)
        search: String,
    })

    const toast = useToast()
    const items = ref(props.videos.data)
    const nextUrl = ref(props.videos.next_page_url)
    const loading = ref(false)
    const sentinel = ref(null)

    // Bu kanalda bir video yayınlanınca ya da kaldırılınca liste kendiliğinden güncellenir
    useLiveVideoList(['videos'], {publicUpdates: true, channelId: props.channel.id})

    // Sıralama değişince liste baştan gelir; aynı sıralamada güncellenince
    // yeni ilk sayfa mevcut listeyle birleştirilir (aşağıda yüklenenler kaybolmaz)
    let currentSort = props.sort
    watch(() => props.videos, videos => {
        if (props.sort !== currentSort) {
            currentSort = props.sort
            items.value = videos.data
            nextUrl.value = videos.next_page_url
            return
        }

        items.value = mergeById(videos.data, items.value)
    })

    const loadMore = async () => {
        if (loading.value || !nextUrl.value) return

        loading.value = true

        try {
            const {data} = await axios.get(nextUrl.value)
            items.value = mergeById(items.value, data.data)
            nextUrl.value = data.next_page_url
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), {rootMargin: '400px'})

    const sorts = [
        {value: 'latest', label: t('Son yüklenenler')},
        {value: 'popular', label: t('Popüler')},
        {value: 'oldest', label: t('En eski')},
    ]
</script>

<template>
<ChannelLayout :channel="channel" :head-title="`${channel.name} · ${$t('Videolar')}`">
    <div v-if="search" class="mb-5 flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-lg font-semibold">{{ $t('“:query” için sonuçlar', {query: search}) }}</h2>
        <Link :href="route('channel.videos', {identifier: channel.identifier})" class="text-sm font-medium text-fg-muted hover:text-fg">
            {{ $t('Aramayı temizle') }}
        </Link>
    </div>

    <div class="mb-6 flex flex-wrap gap-2" role="group" :aria-label="$t('Sıralama')">
        <Link v-for="option in sorts" :key="option.value"
              :href="route('channel.videos', {identifier: channel.identifier, ...(search ? {q: search} : {}), ...(option.value === 'latest' ? {} : {sort: option.value})})"
              preserve-scroll preserve-state :only="['videos', 'sort']"
              :aria-pressed="sort === option.value"
              :class="sort === option.value ? 'border-fg bg-fg text-canvas' : 'border-line text-fg-muted hover:border-muted-strong hover:text-fg'"
              class="inline-flex h-9 items-center rounded-lg border px-3.5 text-sm font-medium transition-colors">
            {{ option.label }}
        </Link>
    </div>

    <div v-if="items.length === 0" class="flex flex-col items-center py-20 text-center text-fg-muted">
        <component :is="search ? SearchX : Clapperboard" class="size-8"/>
        <p class="mt-3">{{ search ? $t('Bu kanalda aramanızla eşleşen video yok.') : $t('Bu kanalda henüz yayınlanmış video yok.') }}</p>
    </div>

    <div v-else class="stagger grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-4 gap-y-10">
        <VideoLists v-for="video in items" :key="video.id" :video="video" preview/>
        <template v-if="loading">
            <TheLoadingSkeleton v-for="n in 4" :key="`skeleton-${n}`"/>
        </template>
    </div>

    <div ref="sentinel" aria-hidden="true"></div>
</ChannelLayout>
</template>
