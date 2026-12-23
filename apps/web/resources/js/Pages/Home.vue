<script setup>
import { computed, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { useIntersectionObserver } from "@vueuse/core";
import { Clock3, SearchX, Users } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import VideoLists from "@Components/VideoLists.vue";
import TheLoadingSkeleton from "@Components/TheLoadingSkeleton.vue";
import NoContent from "@Components/NoContent.vue";
import FilterChips from "@Components/FilterChips.vue";
import Shelf from "@Components/Shelf.vue";
import Button from "@Components/ui/Button.vue";
import { useToast } from "@Composables/useToast.js";
import { mergeById } from "@Utils/array.js";
import { useLiveVideoList } from "@Composables/useLiveVideoList.js";
import {t} from "@Utils/i18n.js";

const props = defineProps({
    videos: Object,
    // 'all' | 'subscriptions' | 'unwatched' | 'today' | 'week' | 'popular'
    // | 'channel:{identifier}' | 'category:{value}' | 'tag:{slug}'
    filter: String,
    channels: Array,
    // [{value, label}]: yalnızca yayında videosu olan kategoriler
    categories: Array,
    // Etiket linkinden gelindiyse {name, slug}
    activeTag: Object,
    // Giriş yapmış kullanıcıya, "Tümü" seçiliyken: {subscriptions, watchLater}
    shelves: Object,
})

const page = usePage()
const toast = useToast()

// ---- Filtreler ----

const chips = computed(() => [
    { value: 'all', label: t('Tümü') },
    ...(props.activeTag ? [{ value: `tag:${props.activeTag.slug}`, label: `#${props.activeTag.name}` }] : []),
    ...(page.props.auth.user ? [{ value: 'subscriptions', label: t('Abonelikler') }] : []),
    ...(page.props.auth.channel ? [{ value: 'unwatched', label: t('İzlemediklerim') }] : []),
    { value: 'today', label: t('Bugün') },
    { value: 'week', label: t('Bu hafta') },
    { value: 'popular', label: t('Popüler') },
    ...props.categories.map(category => ({
        value: `category:${category.value}`,
        label: category.label,
    })),
    ...props.channels.map(channel => ({
        value: `channel:${channel.identifier}`,
        label: channel.name,
        image: channel.channel_photo_url,
    })),
])

// "channel:x", "category:x", "tag:x" kendi parametresine; geri kalanlar ?filter=
const PARAM_PREFIXES = ['channel', 'category', 'tag']

const toParams = value => {
    if (value === 'all') {
        return {}
    }

    const [prefix, ...rest] = value.split(':')

    return PARAM_PREFIXES.includes(prefix) ? { [prefix]: rest.join(':') } : { filter: value }
}

const changeFilter = value => {
    router.get(route('home'), toParams(value), {
        only: ['videos', 'filter', 'shelves', 'activeTag'],
        preserveState: true,
        replace: true,
        onSuccess: () => window.scrollTo({ top: 0 }),
    })
}

// ---- Videolar ----

const videos = ref(props.videos)
const loading = ref(false)
const sentinel = ref(null)

// Sitede bir video yayınlanınca ya da kaldırılınca liste kendiliğinden güncellenir
useLiveVideoList(['videos'], { publicUpdates: true })

// Filtre değişince liste baştan kurulur; canlı güncellemede yüklenmiş sayfalar korunur
let lastFilter = props.filter
watch(() => props.videos, fresh => {
    videos.value = props.filter === lastFilter
        ? { ...videos.value, data: mergeById(fresh.data, videos.value.data) }
        : fresh
    lastFilter = props.filter
})

const loadMore = async () => {
    if (loading.value || !videos.value.next_page_url) {
        return
    }

    loading.value = true

    try {
        const { data } = await axios.get(videos.value.next_page_url)

        videos.value = {
            ...data,
            // Liste arada güncellendiyse sayfalar kayar; aynı video iki kez gösterilmez
            data: mergeById(videos.value.data, data.data),
        }
    } catch (error) {
        toast.error(error)
    } finally {
        loading.value = false
    }
}

useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), { rootMargin: '400px' })

const showShelves = computed(() => props.shelves
    && (props.shelves.subscriptions.length || props.shelves.watchLater.length))
</script>

<template>
    <AppLayout :head-title="$t('Ana sayfa')" :card="false" class="">
        <!-- Filtre şeridi: üst barın altında sabit -->
        <!-- Kenar boşlukları AppLayout'taki <main> dolgusuyla eşleşir; şerit kenardan kenara uzanır -->
        <div class="sticky top-14 z-30 -mx-4 bg-canvas/90 px-4 backdrop-blur-md sm:-mx-6 sm:px-6 lg:-mr-8 lg:-ml-4 lg:pr-8 lg:pl-4">
            <FilterChips :options="chips" :model-value="filter" :label="$t('Videoları filtrele')"
                         @update:model-value="changeFilter"/>
        </div>

        <!-- Kişisel raflar -->
        <div v-if="showShelves" class="mt-4 mb-10 space-y-8">
            <Shelf v-if="shelves.subscriptions.length" :title="$t('Abone olduklarından yeni')" :icon="Users"
                   :href="route('feed.subscriptions.index')">
                <div v-for="video in shelves.subscriptions" :key="video.id" class="w-64 shrink-0 snap-start sm:w-72">
                    <VideoLists :video="video" show-channel-name preview/>
                </div>
            </Shelf>

            <Shelf v-if="shelves.watchLater.length" :title="$t('Daha sonra izle')" :icon="Clock3"
                   :href="route('playlist.watchLater.index')">
                <div v-for="video in shelves.watchLater" :key="video.id" class="w-64 shrink-0 snap-start sm:w-72">
                    <VideoLists :video="video" show-channel-name preview/>
                </div>
            </Shelf>

            <h2 class="border-t border-line pt-6 text-xl font-bold tracking-tight">{{ $t('Tüm videolar') }}</h2>
        </div>

        <NoContent v-if="videos.data.length === 0 && filter === 'all'"
                   :title="$t('Henüz video yok')"
                   :description="$t('Yüklenen videolar burada görünecek. Bu arada kanallara göz atabilirsiniz.')"
                   :link="{text: $t('Kanalları keşfet'), href: route('channels')}"/>

        <NoContent v-else-if="videos.data.length === 0" :icon="SearchX"
                   :title="$t('Bu filtreye uygun video yok')"
                   :description="$t('Başka bir filtre seçin ya da tüm videolara göz atın.')">
            <template #link>
                <Button variant="secondary" @click="changeFilter('all')">{{ $t('Tüm videolar') }}</Button>
            </template>
        </NoContent>

        <!-- Filtre değişince ızgara yeniden kurulur, kartlar yine sırayla gelir -->
        <div v-else :key="filter" class="stagger grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-4 gap-y-10 pt-4">
            <VideoLists v-for="video in videos.data"
                        :key="video.id"
                        :video="video"
                        show-photo
                        show-channel-name
                        preview/>

            <template v-if="loading">
                <TheLoadingSkeleton v-for="n in 4" :key="`skeleton-${n}`"/>
            </template>
        </div>

        <div ref="sentinel" aria-hidden="true"></div>
    </AppLayout>
</template>
