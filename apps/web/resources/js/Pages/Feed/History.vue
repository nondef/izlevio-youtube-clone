<script setup>
import { computed, ref, watch } from "vue";
import { Link, router } from "@inertiajs/vue3";
import { useIntersectionObserver } from "@vueuse/core";
import { CirclePause, History, Search, SearchX, Trash2, X } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import NoContent from "@Components/NoContent.vue";
import Button from "@Components/ui/Button.vue";
import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
import WatchProgressBar from "@Components/WatchProgressBar.vue";
import { markHero } from "@Utils/viewTransition.js";
import { useToast } from "@Composables/useToast.js";
import { formatCompactNumber, formatDuration } from "@Utils/format.js";
import { mergeById } from "@Utils/array.js";
import {intlLocale, t} from "@Utils/i18n.js";

const props = defineProps({
    history: Object,
    filters: Object,
    paused: Boolean,
})

const history = ref(props.history)
const query = ref(props.filters.q ?? '')
const loading = ref(false)
const sentinel = ref(null)
const confirmClear = ref(false)
const clearing = ref(false)
const toast = useToast()

// Arama sonucu gelince liste baştan kurulur
watch(() => props.history, fresh => history.value = fresh)

// Arama Enter'a basınca yapılır
const search = () => {
    const q = query.value.trim()

    if (q === props.filters.q) {
        return
    }

    router.get(route('feed.history.index'), q ? { q } : {}, {
        only: ['history', 'filters'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

// Kutu temizlenince (✕ ya da tümünü silme) tam liste geri gelir
watch(query, value => value === '' && search())

const loadMore = async () => {
    if (loading.value || !history.value.next_page_url) {
        return
    }

    loading.value = true

    try {
        const { data } = await axios.get(history.value.next_page_url)

        history.value = { ...data, data: mergeById(history.value.data, data.data) }
    } catch (error) {
        toast.error(error)
    } finally {
        loading.value = false
    }
}

useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), { rootMargin: '400px' })

// ---- Gün gün gruplama: Bugün, Dün, Pazartesi, 5 Ekim, 5 Ekim 2025 ----

const weekday = new Intl.DateTimeFormat(intlLocale, { weekday: 'long' })
const dayMonth = new Intl.DateTimeFormat(intlLocale, { day: 'numeric', month: 'long' })
const fullDate = new Intl.DateTimeFormat(intlLocale, { day: 'numeric', month: 'long', year: 'numeric' })

const startOfDay = date => new Date(date.getFullYear(), date.getMonth(), date.getDate())

const dayLabel = date => {
    const today = startOfDay(new Date())
    const daysAgo = Math.round((today - startOfDay(date)) / 86_400_000)

    if (daysAgo <= 0) return t('Bugün')
    if (daysAgo === 1) return t('Dün')
    if (daysAgo < 7) return weekday.format(date).replace(/^./, c => c.toLocaleUpperCase(intlLocale))

    return date.getFullYear() === today.getFullYear() ? dayMonth.format(date) : fullDate.format(date)
}

const groups = computed(() => history.value.data.reduce((groups, item) => {
    const label = dayLabel(new Date(item.watched_at))
    const last = groups.at(-1)

    last?.label === label ? last.items.push(item) : groups.push({ label, items: [item] })

    return groups
}, []))

const isEmpty = computed(() => history.value.data.length === 0)
const isSearching = computed(() => props.filters.q !== '')

// ---- Kaldırma ----

const remove = async item => {
    const index = history.value.data.indexOf(item)
    history.value.data.splice(index, 1)

    try {
        await axios.delete(route('feed.history.destroy', { watchHistory: item.id }))
        toast.success(t('Video izleme geçmişinden kaldırıldı'))
    } catch (error) {
        history.value.data.splice(index, 0, item)
        toast.error(error)
    }
}

const clearAll = async () => {
    clearing.value = true

    try {
        await axios.delete(route('feed.history.clear'))
        history.value = { ...history.value, data: [], next_page_url: null }
        query.value = ''
        confirmClear.value = false
        toast.success(t('İzleme geçmişi temizlendi'))
    } catch (error) {
        toast.error(error)
    } finally {
        clearing.value = false
    }
}
</script>

<template>
    <AppLayout :head-title="$t('İzleme geçmişi')" :card="false" class="px-4 py-6 sm:px-6 lg:px-10">
        <div class="mx-auto grid grid-cols-1 max-w-6xl gap-x-12 gap-y-6 lg:grid-cols-[minmax(0,1fr)_17rem]">
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl lg:col-span-2">{{ $t('İzleme geçmişi') }}</h1>

            <!-- Arama ve işlemler: masaüstünde sağda sabit, mobilde listenin üstünde -->
            <aside class="lg:order-last">
                <div class="space-y-1 lg:sticky lg:top-20">
                    <label for="history-search" class="sr-only">{{ $t('İzleme geçmişinde ara') }}</label>
                    <form role="search" class="relative" @submit.prevent="search">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-subtle"/>
                        <input id="history-search"
                               v-model="query"
                               type="search"
                               enterkeyhint="search"
                               :placeholder="$t('İzleme geçmişinde ara')"
                               autocomplete="off"
                               class="block h-11 w-full rounded-full border border-line bg-surface shadow-card pr-4 pl-10 text-sm text-fg placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15">
                    </form>

                    <div
                        class="flex flex-wrap items-center gap-1 pt-2 lg:flex-col lg:items-stretch lg:border-t lg:border-line lg:pt-3 lg:mt-3">
                        <Button variant="ghost" class="lg:justify-start" :disabled="isEmpty && !isSearching"
                                @click="confirmClear = true">
                            <Trash2 class="size-4"/>
                            {{ $t('Tüm izleme geçmişini temizle') }}
                        </Button>
                    </div>

                    <p class="hidden px-4 pt-2 text-xs leading-relaxed text-fg-subtle lg:block">
                        {{ $t('Geçmişten kaldırdığınız videolar yalnızca bu listeden silinir; görüntülenme sayıları değişmez.') }}
                    </p>

                    <!-- Ayarlar → Gizlilik -->
                    <div v-if="paused" class="animate-page-in mt-3 flex gap-3 rounded-2xl bg-muted p-4 text-sm">
                        <CirclePause class="size-5 shrink-0 text-fg-muted"/>
                        <p>
                            {{ $t('İzleme geçmişi duraklatıldı; yeni izledikleriniz burada görünmez.') }}
                            <Link :href="`${route('settings.index')}#gizlilik`" class="font-medium underline">{{ $t('Ayarları aç') }}</Link>
                        </p>
                    </div>
                </div>
            </aside>

            <section class="min-w-0">
                <NoContent v-if="isEmpty && isSearching"
                           :icon="SearchX"
                           :title="$t('Sonuç bulunamadı')"
                           :description="$t('İzleme geçmişinizde “:query” ile eşleşen bir video yok.', {query: filters.q})"/>

                <NoContent v-else-if="isEmpty"
                           :icon="History"
                           :title="$t('İzleme geçmişiniz boş')"
                           :description="$t('İzlediğiniz videolar burada gün gün listelenir, böylece kaldığınız yere kolayca dönebilirsiniz.')"
                           :link="{text: $t('Videolara göz at'), href: route('home')}"/>

                <!-- Arama sonucu gelince liste yeniden kurulur, satırlar yine sırayla gelir -->
                <div v-else :key="filters.q" class="space-y-8">
                    <section v-for="group in groups" :key="group.label" :aria-labelledby="`day-${group.label}`">
                        <h2 :id="`day-${group.label}`" class="mb-3 text-lg font-semibold">{{ group.label }}</h2>

                        <!-- Kaldırılan video sola kayarak söner, altındakiler yukarı kayar (app.css .row) -->
                        <TransitionGroup tag="ul" name="row" class="stagger relative space-y-2">
                            <li v-for="item in group.items" :key="item.id">
                                <article data-hero-scope
                                    class="group relative -mx-2 flex gap-3 rounded-2xl p-2 transition-colors hover:bg-muted/60 sm:gap-4">
                                    <Link :href="route('view', {v: item.video.id})"
                                          class="relative w-40 shrink-0 overflow-hidden rounded-xl bg-muted sm:w-60"
                                          tabindex="-1" aria-hidden="true" data-hero @click.capture="markHero">
                                        <img :src="item.video.video_thumbnail"
                                             loading="lazy"
                                             alt=""
                                             class="aspect-video w-full object-cover">
                                        <span v-if="item.video.duration"
                                              class="absolute right-1.5 bottom-1.5 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
                                        {{ formatDuration(item.video.duration) }}
                                    </span>
                                        <WatchProgressBar :progress="item.video.watch_progress"/>
                                    </Link>

                                    <div class="min-w-0 flex-1 pt-0.5 pr-9">
                                        <h3 class="line-clamp-2 leading-snug font-semibold sm:text-lg">
                                            <Link :href="route('view', {v: item.video.id})" class="hover:text-fg-muted" @click.capture="markHero">
                                                {{ item.video.title }}
                                            </Link>
                                        </h3>

                                        <p class="mt-1 text-xs text-fg-muted sm:text-sm">
                                            <Link v-if="item.video.channel"
                                                  :href="route('channel.home', {identifier: item.video.channel.identifier})"
                                                  class="hover:text-fg">
                                                {{ item.video.channel.name }}
                                            </Link>
                                            <span aria-hidden="true"> · </span>
                                            {{ $tc(':count görüntülenme', item.video.view_count, {count: formatCompactNumber(item.video.view_count)}) }}
                                        </p>

                                        <p v-if="item.video.description"
                                           class="mt-2 hidden line-clamp-2 text-sm text-fg-subtle sm:block">
                                            {{ item.video.description }}
                                        </p>
                                    </div>

                                    <Button variant="ghost" size="icon-sm"
                                            class="absolute top-2 right-2 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                                            :aria-label="$t(':title videosunu geçmişten kaldır', {title: item.video.title})"
                                            :title="$t('İzleme geçmişinden kaldır')"
                                            @click="remove(item)">
                                        <X class="size-5"/>
                                    </Button>
                                </article>
                            </li>
                        </TransitionGroup>
                    </section>

                    <div v-if="loading" class="space-y-2" role="status">
                        <div v-for="n in 3" :key="n" class="flex skeleton gap-3 p-2 sm:gap-4">
                            <div class="aspect-video w-40 shrink-0 rounded-xl bg-muted sm:w-60"></div>
                            <div class="flex-1 space-y-2 pt-1">
                                <div class="h-4 w-4/5 rounded-full bg-muted"></div>
                                <div class="h-3 w-1/3 rounded-full bg-muted"></div>
                            </div>
                        </div>
                        <span class="sr-only">{{ $t('Yükleniyor...') }}</span>
                    </div>
                </div>

                <div ref="sentinel" aria-hidden="true"></div>
            </section>
        </div>

        <ConfirmDialog v-model:open="confirmClear"
                       :loading="clearing"
                       :title="$t('İzleme geçmişi temizlensin mi?')"
                       :description="$t('İzlediğiniz tüm videolar bu listeden kaldırılır. Bu işlem geri alınamaz.')"
                       :confirm-label="$t('Geçmişi temizle')"
                       @confirm="clearAll"/>
    </AppLayout>
</template>
