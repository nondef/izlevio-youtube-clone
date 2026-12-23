<script setup>
    import {computed, ref, watch} from "vue";
    import {router} from "@inertiajs/vue3";
    import {useIntersectionObserver} from "@vueuse/core";
    import {Search, SearchX, SlidersHorizontal, X} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import NoContent from "@Components/NoContent.vue";
    import Button from "@Components/ui/Button.vue";
    import FilterChips from "@Components/FilterChips.vue";
    import SearchVideoRow from "@Components/SearchVideoRow.vue";
    import SubscriptionRow from "@Components/Subscriptions/SubscriptionRow.vue";
    import PlaylistCard from "@Components/Playlist/PlaylistCard.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        // {q, type, date?, duration?, sort?}
        filters: Object,
        // Videolar (Tümü / Videolar) ya da null
        videos: Object,
        // Tümü: ilk 3 kanal (dizi); Kanallar: sayfalı liste
        channels: [Array, Object],
        // Oynatma listeleri sekmesi: sayfalı liste
        playlists: Object,
    })

    const toast = useToast()

    // ---- Filtreler ----

    const types = [
        {value: 'all', label: t('Tümü')},
        {value: 'videos', label: t('Videolar')},
        {value: 'channels', label: t('Kanallar')},
        {value: 'playlists', label: t('Oynatma listeleri')},
    ]

    const filterGroups = [
        {key: 'date', label: t('Yükleme tarihi'), options: [
            {value: 'today', label: t('Bugün')},
            {value: 'week', label: t('Bu hafta')},
            {value: 'month', label: t('Bu ay')},
            {value: 'year', label: t('Bu yıl')},
        ]},
        {key: 'duration', label: t('Süre'), options: [
            {value: 'short', label: t('4 dakikadan kısa')},
            {value: 'medium', label: t('4–20 dakika')},
            {value: 'long', label: t('20 dakikadan uzun')},
        ]},
        {key: 'sort', label: t('Sıralama ölçütü'), options: [
            {value: 'relevance', label: t('Alaka düzeyi')},
            {value: 'date', label: t('Yükleme tarihi')},
            {value: 'views', label: t('Görüntülenme sayısı')},
        ]},
    ]

    const videoFilters = computed(() => ['all', 'videos'].includes(props.filters.type))
    const activeFilters = computed(() => filterGroups.filter(group => props.filters[group.key] && !(group.key === 'sort' && props.filters.sort === 'relevance')))
    const filtersOpen = ref(activeFilters.value.length > 0)

    const visit = changes => {
        const params = {...props.filters, ...changes}
        // Varsayılan değerler adrese yazılmaz
        Object.keys(params).forEach(key => (!params[key] || params[key] === 'all' || params[key] === 'relevance') && delete params[key])
        router.get(route('search.results'), params)
    }

    // Aynı seçeneğe tekrar basınca filtre kalkar
    const toggleFilter = (key, value) => visit({[key]: props.filters[key] === value ? null : value})
    const clearFilters = () => visit({date: null, duration: null, sort: null})

    // ---- Sayfadaki arama kutusu (dar ekranda üst bardaki arama yalnızca ikon) ----

    const query = ref(props.filters.q)
    const search = () => query.value.trim() && visit({q: query.value.trim()})

    // ---- Sonuçlar ve sonsuz kaydırma ----

    const paginated = computed(() => ({videos: props.videos, channels: props.filters.type === 'channels' ? props.channels : null, playlists: props.playlists})[
        props.filters.type === 'channels' ? 'channels' : props.filters.type === 'playlists' ? 'playlists' : 'videos'
    ])

    const items = ref(paginated.value?.data ?? [])
    const nextUrl = ref(paginated.value?.next_page_url ?? null)
    const loading = ref(false)
    const sentinel = ref(null)

    watch(paginated, fresh => {
        items.value = fresh?.data ?? []
        nextUrl.value = fresh?.next_page_url ?? null
    })

    const loadMore = async () => {
        if (loading.value || !nextUrl.value) return

        loading.value = true

        try {
            const {data} = await axios.get(nextUrl.value)
            const known = new Set(items.value.map(item => item.id))
            items.value = [...items.value, ...data.data.filter(item => !known.has(item.id))]
            nextUrl.value = data.next_page_url
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), {rootMargin: '400px'})

    const topChannels = computed(() => props.filters.type === 'all' ? props.channels : [])
    const empty = computed(() => items.value.length === 0 && topChannels.value.length === 0)
</script>

<template>
<AppLayout :head-title="filters.q ? `${filters.q} - Arama` : 'Arama'" :card="false" class="">
    <div class="mx-auto max-w-5xl pt-2">
        <form role="search" class="relative" @submit.prevent="search">
            <label for="results-search" class="sr-only">{{ $t('Ara') }}</label>
            <Search class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-fg-subtle"/>
            <input id="results-search" v-model="query" type="search" enterkeyhint="search" autocomplete="off"
                   :placeholder="$t('Video, kanal ya da liste ara')"
                   class="block h-12 w-full rounded-full border border-line bg-surface shadow-card pr-4 pl-12 text-base placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15">
        </form>

        <template v-if="filters.q">
            <!-- Sekmeler ve filtreler -->
            <div class="mt-2 flex items-center gap-2">
                <div class="min-w-0 flex-1">
                    <FilterChips :options="types" :model-value="filters.type" :label="$t('Sonuç türü')"
                                 @update:model-value="type => visit({type})"/>
                </div>
                <Button v-if="videoFilters" variant="ghost" size="sm" :aria-expanded="filtersOpen" @click="filtersOpen = !filtersOpen">
                    <SlidersHorizontal class="size-4"/>
                    {{ $t('Filtreler') }}
                    <span v-if="activeFilters.length" class="flex size-5 items-center justify-center rounded-full bg-accent text-xs text-accent-fg">
                        {{ activeFilters.length }}
                    </span>
                </Button>
            </div>

            <section v-if="videoFilters && filtersOpen" :aria-label="$t('Filtreler')"
                     class="mt-2 grid grid-cols-1 gap-6 rounded-2xl border border-line bg-surface shadow-card p-5 sm:grid-cols-3">
                <fieldset v-for="group in filterGroups" :key="group.key">
                    <legend class="border-b border-line pb-2 text-xs font-semibold tracking-wide text-fg-muted uppercase">{{ group.label }}</legend>
                    <ul class="mt-2 space-y-0.5">
                        <li v-for="option in group.options" :key="option.value">
                            <button type="button" :aria-pressed="(filters[group.key] ?? (group.key === 'sort' ? 'relevance' : null)) === option.value"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-left text-sm transition-colors hover:bg-muted aria-pressed:font-semibold aria-pressed:text-fg"
                                    :class="(filters[group.key] ?? (group.key === 'sort' ? 'relevance' : null)) === option.value ? 'text-fg' : 'text-fg-muted'"
                                    @click="toggleFilter(group.key, option.value)">
                                {{ option.label }}
                                <X v-if="filters[group.key] === option.value && option.value !== 'relevance'" class="size-3.5"/>
                            </button>
                        </li>
                    </ul>
                </fieldset>
                <div v-if="activeFilters.length" class="sm:col-span-3">
                    <Button variant="ghost" size="sm" @click="clearFilters">{{ $t('Filtreleri temizle') }}</Button>
                </div>
            </section>

            <!-- Sonuç yok -->
            <NoContent v-if="empty && !loading" :icon="SearchX"
                       :title="$t('“:query” için sonuç bulunamadı', {query: filters.q})"
                       :description="activeFilters.length ? $t('Filtreleri kaldırmayı ya da farklı kelimeler denemeyi deneyin.') : $t('Yazımı kontrol edin ya da farklı kelimelerle arayın.')">
                <template #link>
                    <Button v-if="activeFilters.length" variant="secondary" @click="clearFilters">{{ $t('Filtreleri temizle') }}</Button>
                </template>
            </NoContent>

            <div v-else class="mt-4">
                <!-- Tümü: en çok abonesi olan eşleşen kanallar -->
                <template v-if="topChannels.length">
                    <ul class="divide-y divide-line">
                        <li v-for="channel in topChannels" :key="channel.id"><SubscriptionRow :channel="channel"/></li>
                    </ul>
                    <hr v-if="items.length" class="my-4 border-line">
                </template>

                <ul v-if="filters.type === 'channels'" class="stagger divide-y divide-line">
                    <li v-for="channel in items" :key="channel.id"><SubscriptionRow :channel="channel"/></li>
                </ul>

                <div v-else-if="filters.type === 'playlists'" class="stagger grid grid-cols-[repeat(auto-fill,minmax(min(100%,15rem),1fr))] gap-x-4 gap-y-8">
                    <PlaylistCard v-for="playlist in items" :key="playlist.id" :playlist="playlist"/>
                </div>

                <div v-else class="stagger space-y-5">
                    <SearchVideoRow v-for="video in items" :key="video.id" :video="video" :query="filters.q"/>
                </div>

                <div v-if="loading" class="mt-5 space-y-5" role="status">
                    <div v-for="n in 3" :key="n" class="flex skeleton flex-col gap-3 sm:flex-row sm:gap-4">
                        <div class="aspect-video w-full shrink-0 rounded-xl bg-muted sm:w-80 lg:w-[22rem]"></div>
                        <div class="flex-1 space-y-2 pt-1">
                            <div class="h-4 w-4/5 rounded-full bg-muted"></div>
                            <div class="h-3 w-1/3 rounded-full bg-muted"></div>
                        </div>
                    </div>
                    <span class="sr-only">{{ $t('Yükleniyor...') }}</span>
                </div>
            </div>

            <div ref="sentinel" aria-hidden="true"></div>
        </template>

        <NoContent v-else :icon="Search" :title="$t('Ne izlemek istersiniz?')"
                   :description="$t('Video başlığı, kanal adı ya da açıklamada geçen kelimelerle arayın.')"/>
    </div>
</AppLayout>
</template>
