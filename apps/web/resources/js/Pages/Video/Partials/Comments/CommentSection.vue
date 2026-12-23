<script setup>
    import {onBeforeUnmount, ref} from "vue";
    import {usePage} from "@inertiajs/vue3";
    import {useIntersectionObserver} from "@vueuse/core";
    import {ArrowUp, ListFilter, MessageSquare} from "@lucide/vue";
    import {
        DropdownMenuContent,
        DropdownMenuPortal,
        DropdownMenuRadioGroup,
        DropdownMenuRadioItem,
        DropdownMenuRoot,
        DropdownMenuTrigger,
    } from "reka-ui";
    import CommentForm from "./CommentForm.vue";
    import CommentItem from "./CommentItem.vue";
    import {useToast} from "@Composables/useToast.js";
    import {listen} from "@Services/realtime.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        // İlk sayfa, "En iyi yorumlar" sırasıyla (bkz. App\Support\CommentFeed)
        comments: {
            type: Object,
            required: true,
        },
        video: {
            type: Object,
            required: true,
        },
    })

    const page = usePage()
    const toast = useToast()

    const items = ref(props.comments.data)
    const nextUrl = ref(props.comments.next_page_url)
    const count = ref(props.video.comments_count ?? 0)
    const loading = ref(false)
    const sentinel = ref(null)

    // Sayfa numarasıyla sayfalandığı için arada eklenen yorumlar tekrar gelebilir
    const appendUnique = (list, incoming) => {
        const known = new Set(list.map(item => item.id))
        return [...list, ...incoming.filter(item => !known.has(item.id))]
    }

    // ---- Sıralama ----

    const sorts = [
        {value: 'top', label: t('En iyi yorumlar')},
        {value: 'newest', label: t('En yeniler')},
    ]
    const sort = ref('top')

    const changeSort = async value => {
        sort.value = value
        loading.value = true
        items.value = []

        try {
            const {data} = await axios.get(route('comments.index', {video: props.video.id, sort: value}))
            items.value = data.data
            nextUrl.value = data.next_page_url
            pendingIds.value = []
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    const loadMore = async () => {
        if (loading.value || !nextUrl.value) {
            return
        }

        loading.value = true

        try {
            const {data} = await axios.get(nextUrl.value)
            items.value = appendUnique(items.value, data.data)
            nextUrl.value = data.next_page_url
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), {rootMargin: '400px'})

    // ---- Yorum ekle / sil ----

    // Yeni yorum sabitlenmiş yorumun altına eklenir
    const insertTop = comment => {
        const pinned = items.value[0]?.pinned_at ? [items.value[0]] : []
        items.value = [...pinned, comment, ...items.value.slice(pinned.length).filter(item => item.id !== comment.id)]
    }

    const store = async text => {
        try {
            const {data} = await axios.post(route('comments.store', {video: props.video.id}), {text})
            insertTop(data)
            count.value++
        } catch (error) {
            toast.error(error)
            throw error
        }
    }

    const remove = comment => {
        items.value = items.value.filter(item => item.id !== comment.id)
        count.value--
    }

    // ---- Sabitle: videoda tek sabit yorum, en üstte ----

    const togglePin = async comment => {
        try {
            const {data} = await axios.put(route('comments.pin', {comment: comment.id}))

            items.value.forEach(item => item.pinned_at = null)
            comment.pinned_at = data.pinned_at

            if (data.pinned_at) {
                items.value = [comment, ...items.value.filter(item => item.id !== comment.id)]
            }

            toast.success(data.pinned_at ? t('Yorum sabitlendi') : t('Sabitleme kaldırıldı'))
        } catch (error) {
            toast.error(error)
        }
    }

    // ---- Canlı güncelleme (Reverb): başkalarının yorumları ----

    const pendingIds = ref([])

    const isMine = event => event.user_id === page.props.auth.user?.id

    const stopListening = listen(`videos.${props.video.id}.comments`, 'comments.changed', event => {
        // Yanıtlar ilgili yorumda (CommentItem) işlenir
        if (event.parent_id) return

        if (event.action === 'created' && !isMine(event)) {
            pendingIds.value = [...pendingIds.value, event.comment_id]
            count.value++
        }

        if (event.action === 'deleted') {
            const shown = items.value.some(item => item.id === event.comment_id)
            const pending = pendingIds.value.includes(event.comment_id)

            if (shown) remove({id: event.comment_id})
            else if (pending || !isMine(event)) count.value--

            pendingIds.value = pendingIds.value.filter(id => id !== event.comment_id)
        }
    })

    onBeforeUnmount(stopListening)

    const showPending = async () => {
        try {
            const {data} = await axios.get(route('comments.index', {video: props.video.id, sort: 'newest'}))
            const fresh = data.data.filter(item => pendingIds.value.includes(item.id))

            // En yenisi en üstte olacak şekilde sırayla eklenir
            fresh.reverse().forEach(insertTop)
            pendingIds.value = []
        } catch (error) {
            toast.error(error)
        }
    }
</script>

<template>
<section aria-labelledby="comments-title" class="mt-6">
    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
        <h2 id="comments-title" class="text-lg font-bold">{{ $tc(':count yorum', count) }}</h2>

        <DropdownMenuRoot v-if="count > 0">
            <DropdownMenuTrigger class="flex h-9 items-center gap-2 rounded-full px-3 text-sm font-semibold hover:bg-muted">
                <ListFilter class="size-4"/>
                {{ $t('Sırala') }}
                <span class="sr-only">: {{ sorts.find(option => option.value === sort).label }}</span>
            </DropdownMenuTrigger>
            <DropdownMenuPortal>
                <DropdownMenuContent align="start" :side-offset="4"
                                     class="z-50 min-w-48 rounded-xl border border-line bg-surface-raised p-1 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
                    <DropdownMenuRadioGroup :model-value="sort" @update:model-value="changeSort">
                        <DropdownMenuRadioItem v-for="option in sorts" :key="option.value" :value="option.value"
                                               class="flex cursor-pointer items-center rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-muted data-[state=checked]:font-semibold data-[state=checked]:text-accent">
                            {{ option.label }}
                        </DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenuPortal>
        </DropdownMenuRoot>
    </div>

    <CommentForm class="mt-5" :submit="store"/>

    <!-- Başkaları yorum yazınca -->
    <div v-if="pendingIds.length" class="mt-6 flex justify-center">
        <button type="button" class="flex h-9 items-center gap-2 rounded-full bg-accent px-4 text-sm font-semibold text-accent-fg shadow-lg hover:bg-accent-hover"
                @click="showPending">
            <ArrowUp class="size-4"/>
            {{ $tc(':count yeni yorum', pendingIds.length) }}
        </button>
    </div>

    <div v-if="items.length === 0 && !loading" class="mt-10 flex flex-col items-center text-center text-fg-muted">
        <MessageSquare class="size-8"/>
        <p class="mt-3 text-sm">{{ $t('Henüz yorum yok. İlk yorumu siz yapın!') }}</p>
    </div>

    <!-- İlk yorumlar sırayla gelir (stagger); sabitlenince yer değiştirmesi kayarak olur -->
    <TransitionGroup tag="div" class="stagger mt-8 space-y-6" move-class="transition-transform duration-300">
        <CommentItem v-for="comment in items" :key="comment.id"
                     :comment="comment" :video="video" @deleted="remove" @toggle-pin="togglePin"/>
    </TransitionGroup>

    <div v-if="loading" class="mt-6 space-y-6">
        <div v-for="n in 2" :key="`skeleton-${n}`" class="flex skeleton gap-3">
            <div class="size-9 shrink-0 rounded-full bg-muted"></div>
            <div class="flex-1 space-y-2 pt-1">
                <div class="h-3 w-32 rounded-full bg-muted"></div>
                <div class="h-3 w-3/4 rounded-full bg-muted"></div>
            </div>
        </div>
    </div>

    <div ref="sentinel" aria-hidden="true"></div>
</section>
</template>
