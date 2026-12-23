<script setup>
    import {computed, reactive, ref, watch} from "vue";
    import {router, usePage} from "@inertiajs/vue3";
    import {useIntersectionObserver, watchDebounced} from "@vueuse/core";
    import {Clapperboard, Search, SearchX, TrendingUp, X} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import ChannelCard from "@Components/ChannelCard.vue";
    import ChannelTile from "@Components/ChannelTile.vue";
    import Shelf from "@Components/Shelf.vue";
    import NoContent from "@Components/NoContent.vue";
    import Button from "@Components/ui/Button.vue";
    import SegmentedControl from "@Components/ui/SegmentedControl.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        channels: Object,
        // {q, sort, subscribed: null | 'yes' | 'no'}
        filters: Object,
        // Filtresiz keşifte: {rising, active}; yoksa null
        featured: Object,
    })

    const toast = useToast()
    const page = usePage()

    // ---- Liste + sonsuz kaydırma ----
    const items = ref(props.channels.data)
    const nextUrl = ref(props.channels.next_page_url)
    const loading = ref(false)
    const sentinel = ref(null)

    watch(() => props.channels, channels => {
        items.value = channels.data
        nextUrl.value = channels.next_page_url
    })

    const loadMore = async () => {
        if (loading.value || !nextUrl.value) return

        loading.value = true

        try {
            const {data} = await axios.get(nextUrl.value)
            items.value = [...items.value, ...data.data]
            nextUrl.value = data.next_page_url
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), {rootMargin: '400px'})

    // ---- Arama ve sıralama (URL'de tutulur) ----
    const form = reactive({...props.filters})

    const apply = () => router.get(route('channels'), {
        ...(form.q ? {q: form.q} : {}),
        ...(form.sort !== 'popular' ? {sort: form.sort} : {}),
        ...(form.subscribed ? {subscribed: form.subscribed} : {}),
    }, {preserveState: true, preserveScroll: true, replace: true, only: ['channels', 'filters', 'featured']})

    watchDebounced(() => form.q, apply, {debounce: 300})
    watch(() => [form.sort, form.subscribed], apply)

    // Giriş yapan kullanıcı: abone olduklarını ayırabilir
    const subscriptionFilters = [
        {value: null, label: t('Tümü')},
        {value: 'yes', label: t('Abone olduklarım')},
        {value: 'no', label: t('Abone olmadıklarım')},
    ]

    // Sunucudan gelen filtrelere göre (yazarken değil, sonuçlar gelince)
    const gridKey = computed(() => `${props.filters.q}|${props.filters.sort}|${props.filters.subscribed}`)

    const sorts = [
        {value: 'popular', label: t('Popüler')},
        {value: 'newest', label: t('Yeni')},
        {value: 'name', label: 'A–Z'},
    ]
</script>

<template>
<AppLayout :head-title="$t('Kanallar')" :card="false" class="">
    <!-- Başlık -->
    <header class="relative overflow-hidden rounded-3xl border border-line bg-surface shadow-card px-6 py-10 sm:px-10 sm:py-14">
        <!-- Arkadaki renk lekesi yavaşça süzülür -->
        <div class="animate-float pointer-events-none absolute -top-24 -right-24 size-80 rounded-full bg-accent/15 blur-3xl" aria-hidden="true"></div>
        <p class="text-xs font-semibold tracking-widest text-accent uppercase">{{ $t('Keşfet') }}</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">{{ $t('Kanalları keşfedin') }}</h1>
        <p class="mt-2 max-w-xl text-fg-muted">{{ $t('Yeni içerik üreticileri bulun, sevdiklerinize abone olun ve videolarından haberdar olun.') }}</p>

        <div class="relative mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
            <label class="relative flex-1 sm:max-w-md">
                <span class="sr-only">{{ $t('Kanal ara') }}</span>
                <Search class="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-fg-subtle"/>
                <input v-model="form.q" type="search" :placeholder="$t('Kanal adı veya @kullanıcı adı')"
                       class="h-12 w-full rounded-2xl border border-line bg-canvas pr-4 pl-11 text-sm text-fg placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15">
            </label>

            <SegmentedControl v-model="form.sort" :options="sorts" :label="$t('Sıralama')"/>
        </div>

        <div v-if="page.props.auth.user" class="relative mt-3 flex flex-wrap gap-2" role="radiogroup" :aria-label="$t('Abonelik')">
            <button v-for="option in subscriptionFilters" :key="String(option.value)" type="button" role="radio"
                    :aria-checked="form.subscribed === option.value"
                    :class="form.subscribed === option.value ? 'bg-fg text-canvas' : 'bg-muted text-fg hover:bg-muted-strong'"
                    class="h-8 rounded-lg px-3 text-sm font-medium transition-colors"
                    @click="form.subscribed = option.value">
                {{ option.label }}
            </button>
        </div>
    </header>

    <!-- Öne çıkanlar: yalnızca arama/filtre yokken -->
    <div v-if="featured" class="mt-8 space-y-8">
        <Shelf v-if="featured.rising.length" :title="$t('Bu hafta yükselenler')" :icon="TrendingUp">
            <div v-for="channel in featured.rising" :key="channel.id" class="w-52 shrink-0 snap-start">
                <ChannelTile :channel="channel"/>
            </div>
        </Shelf>
        <Shelf v-if="featured.active.length" :title="$t('Yeni video yükleyenler')" :icon="Clapperboard">
            <div v-for="channel in featured.active" :key="channel.id" class="w-52 shrink-0 snap-start">
                <ChannelTile :channel="channel"/>
            </div>
        </Shelf>
        <h2 class="border-t border-line pt-6 text-xl font-bold tracking-tight">{{ $t('Tüm kanallar') }}</h2>
    </div>

    <!-- Sonuçlar -->
    <div class="mt-8">
        <div v-if="items.length === 0 && form.q" class="flex flex-col items-center py-20 text-center">
            <SearchX class="size-8 text-fg-subtle"/>
            <p class="mt-3 font-semibold">{{ $t('“:query” ile eşleşen kanal yok', {query: form.q}) }}</p>
            <Button variant="outline" size="sm" class="mt-5" @click="form.q = ''"><X class="size-4"/> {{ $t('Aramayı temizle') }}</Button>
        </div>

        <div v-else-if="items.length === 0 && form.subscribed" class="flex flex-col items-center py-20 text-center">
            <SearchX class="size-8 text-fg-subtle"/>
            <p class="mt-3 font-semibold">
                {{ form.subscribed === 'yes' ? $t('Henüz bir kanala abone değilsiniz') : $t('Abone olmadığınız kanal kalmadı') }}
            </p>
            <Button variant="outline" size="sm" class="mt-5" @click="form.subscribed = null">{{ $t('Tüm kanalları göster') }}</Button>
        </div>

        <NoContent v-else-if="items.length === 0"
                   :title="$t('Buralar henüz sakin')"
                   :description="$t('Henüz keşfedilecek başka kanal yok. Kendi kanalınızı oluşturup ilk videonuzu paylaşın.')"
                   :link="page.props.auth.user ? null : {text: $t('Kayıt ol ve başla'), href: route('register')}"/>

        <!-- Arama, sıralama ya da filtre değişince ızgara yeniden kurulur; kartlar yine sırayla gelir -->
        <div v-else :key="gridKey" class="stagger grid grid-cols-[repeat(auto-fill,minmax(min(100%,19rem),1fr))] gap-5">
            <ChannelCard v-for="channel in items" :key="channel.id" :channel="channel"/>

            <template v-if="loading">
                <div v-for="n in 3" :key="`skeleton-${n}`" class="skeleton overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
                    <div class="h-24 bg-muted"></div>
                    <div class="space-y-3 p-5">
                        <div class="-mt-14 size-20 rounded-full bg-muted-strong"></div>
                        <div class="h-4 w-1/2 rounded-full bg-muted"></div>
                        <div class="h-3 w-3/4 rounded-full bg-muted"></div>
                    </div>
                </div>
            </template>
        </div>

        <div ref="sentinel" aria-hidden="true"></div>
    </div>
</AppLayout>
</template>
