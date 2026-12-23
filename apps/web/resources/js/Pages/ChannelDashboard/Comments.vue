<script setup>
    import {ref, watch} from "vue";
    import {router} from "@inertiajs/vue3";
    import {useIntersectionObserver} from "@vueuse/core";
    import {MessageSquare, Search} from "@lucide/vue";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import StudioComment from "@Components/Studio/StudioComment.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        channel: Object,
        comments: Object,
        // {status: 'unanswered' | 'all', video?, q?}
        filters: Object,
        // Video filtresi: yorum almış videolar
        videos: Array,
        unansweredCount: Number,
    })

    const toast = useToast()

    // ---- Filtreler (adreste tutulur) ----

    const query = ref(props.filters.q ?? '')

    const visit = changes => {
        const params = {...props.filters, ...changes}
        Object.keys(params).forEach(key => (!params[key] || (key === 'status' && params[key] === 'unanswered')) && delete params[key])
        router.get(route('channel-dashboard.comments.index', {channel: props.channel.id}), params,
            {preserveState: true, preserveScroll: true, replace: true, only: ['comments', 'filters', 'unansweredCount']})
    }

    const statuses = [
        {value: 'unanswered', label: t('Yanıtlanmamış')},
        {value: 'all', label: t('Tümü')},
    ]

    // ---- Liste ve sonsuz kaydırma ----

    const items = ref(props.comments.data)
    const nextUrl = ref(props.comments.next_page_url)
    const loading = ref(false)
    const sentinel = ref(null)

    watch(() => props.comments, fresh => {
        items.value = fresh.data
        nextUrl.value = fresh.next_page_url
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

    const remove = comment => items.value = items.value.filter(item => item.id !== comment.id)

    // Videoda tek sabit yorum: aynı videonun diğer yorumlarındaki rozet kalkar
    const onPinned = (comment, pinnedAt) => items.value.forEach(item => {
        if (item.video_id === comment.video_id) {
            item.pinned_at = item.id === comment.id ? pinnedAt : null
        }
    })
</script>

<template>
<ChannelDashboard :head-title="$t('Yorumlar')" :title="$t('Yorumlar')"
                  :description="$t('Tüm videolarınızdaki yorumları tek yerden yanıtlayın ve yönetin.')">
    <div class="rounded-2xl border border-line bg-surface shadow-card">
        <!-- Filtreler -->
        <div class="flex flex-col gap-3 border-b border-line p-4 sm:flex-row sm:flex-wrap sm:items-center sm:px-6">
            <div class="flex rounded-xl bg-muted p-1" role="radiogroup" :aria-label="$t('Durum')">
                <button v-for="status in statuses" :key="status.value" type="button" role="radio"
                        :aria-checked="filters.status === status.value"
                        :class="filters.status === status.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'"
                        class="flex h-8 items-center gap-2 rounded-lg px-3 text-sm font-semibold transition"
                        @click="visit({status: status.value})">
                    {{ status.label }}
                    <span v-if="status.value === 'unanswered' && unansweredCount"
                          class="rounded-full bg-accent px-1.5 text-xs text-accent-fg tabular-nums">{{ unansweredCount }}</span>
                </button>
            </div>

            <label class="flex items-center gap-2 text-sm">
                <span class="sr-only">{{ $t('Video@@tekil') }}</span>
                <select :value="filters.video ?? ''" @change="visit({video: $event.target.value || null})"
                        class="h-10 max-w-64 rounded-xl border border-line bg-canvas pr-8 pl-3 text-sm focus:border-accent focus:ring-3 focus:ring-accent/15">
                    <option value="">{{ $t('Tüm videolar') }}</option>
                    <option v-for="video in videos" :key="video.id" :value="video.id">{{ video.title }}</option>
                </select>
            </label>

            <form role="search" class="relative sm:ml-auto sm:w-64" @submit.prevent="visit({q: query.trim() || null})">
                <label for="studio-comment-search" class="sr-only">{{ $t('Yorumlarda ara') }}</label>
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle"/>
                <input id="studio-comment-search" v-model="query" type="search" enterkeyhint="search" :placeholder="$t('Yorumlarda ara')"
                       class="h-10 w-full rounded-xl border border-line bg-canvas pr-3 pl-9 text-sm placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15"
                       @search="!query && visit({q: null})">
            </form>
        </div>

        <!-- Liste -->
        <div v-if="items.length === 0 && !loading" class="flex flex-col items-center px-6 py-20 text-center">
            <span class="flex size-14 items-center justify-center rounded-2xl bg-muted text-fg-muted"><MessageSquare class="size-7"/></span>
            <p class="mt-4 font-semibold">
                {{ filters.q || filters.video ? $t('Filtrelere uyan yorum yok') : filters.status === 'unanswered' ? $t('Yanıt bekleyen yorum yok') : $t('Henüz yorum yok') }}
            </p>
            <p class="mt-1 max-w-sm text-sm text-fg-muted">
                {{ filters.status === 'unanswered' && !filters.q && !filters.video ? $t('Tüm yorumları yanıtladınız. Yeni yorumlar geldikçe burada görünür.') : $t('İzleyiciler yorum yaptıkça burada görünür.') }}
            </p>
        </div>

        <ul v-else class="stagger divide-y divide-line">
            <li v-for="comment in items" :key="comment.id">
                <StudioComment :comment="comment" @removed="remove" @pinned="onPinned"/>
            </li>
        </ul>

        <div v-if="loading" class="space-y-4 p-6" role="status">
            <div v-for="n in 2" :key="n" class="flex skeleton gap-3">
                <div class="size-9 shrink-0 rounded-full bg-muted"></div>
                <div class="flex-1 space-y-2 pt-1">
                    <div class="h-3 w-32 rounded-full bg-muted"></div>
                    <div class="h-3 w-3/4 rounded-full bg-muted"></div>
                </div>
            </div>
            <span class="sr-only">{{ $t('Yükleniyor...') }}</span>
        </div>
    </div>

    <div ref="sentinel" aria-hidden="true"></div>
</ChannelDashboard>
</template>
