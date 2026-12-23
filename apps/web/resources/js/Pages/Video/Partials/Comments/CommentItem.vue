<script setup>
    import {computed, onBeforeUnmount, ref} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {ChevronDown, ChevronUp, Flag, Heart, MoreVertical, Pencil, Pin, PinOff, Trash2} from "@lucide/vue";
    import {
        AlertDialogAction,
        AlertDialogCancel,
        AlertDialogContent,
        AlertDialogDescription,
        AlertDialogOverlay,
        AlertDialogPortal,
        AlertDialogRoot,
        AlertDialogTitle,
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuPortal,
        DropdownMenuRoot,
        DropdownMenuTrigger,
    } from "reka-ui";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import VoteButtons from "@Components/VoteButtons.vue";
    import RichText from "@Components/RichText.vue";
    import CommentForm from "./CommentForm.vue";
    import ReportDialog from "@Components/ReportDialog.vue";
    import {useAuthPrompt} from "@Composables/useAuthPrompt.js";
    import {useToast} from "@Composables/useToast.js";
    import {listen} from "@Services/realtime.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        comment: {
            type: Object,
            required: true,
        },
        video: {
            type: Object,
            required: true,
        },
        // Yanıtlar tek seviye: bir yanıta yanıt verilince aynı başlığa eklenir
        isReply: Boolean,
    })

    const emit = defineEmits(['deleted', 'reply', 'toggle-pin'])

    const page = usePage()
    const toast = useToast()
    const {requireAuth} = useAuthPrompt()

    const content = ref(props.comment.content)
    const edited = ref(props.comment.updated_at > props.comment.created_at)
    const editing = ref(false)
    const confirmDelete = ref(false)

    const author = computed(() => props.comment.user?.channel)
    const authorUrl = computed(() => author.value
        ? route('channel.home', {identifier: author.value.identifier})
        : null)

    const userId = computed(() => page.props.auth.user?.id)
    const canEdit = computed(() => userId.value === props.comment.user_id)
    const canDelete = computed(() => canEdit.value || userId.value === props.video.channel.user_id)
    const isVideoOwner = computed(() => props.comment.user_id === props.video.channel.user_id)
    // Video sahibi: sabitler ve kalp bırakır
    const canModerate = computed(() => !!userId.value && userId.value === props.video.channel.user_id)
    // Başkasının yorumu şikayet edilebilir; misafire önce giriş penceresi açılır
    const canReport = computed(() => userId.value !== props.comment.user_id)
    const reportOpen = ref(false)
    const openReport = () => requireAuth() && (reportOpen.value = true)

    // ---- Kalp ----
    const hearted = ref(!!props.comment.hearted_at)

    const toggleHeart = async () => {
        hearted.value = !hearted.value

        try {
            const {data} = await axios.put(route('comments.heart', {comment: props.comment.id}))
            hearted.value = !!data.hearted_at
        } catch (error) {
            hearted.value = !hearted.value
            toast.error(error)
        }
    }

    // ---- Düzenle / sil ----
    const update = async text => {
        try {
            const {data} = await axios.patch(route('comments.update', {comment: props.comment.id}), {content: text})
            content.value = data.content
            edited.value = true
            editing.value = false
        } catch (error) {
            toast.error(error)
            throw error
        }
    }

    const destroy = async () => {
        try {
            await axios.delete(route('comments.destroy', {comment: props.comment.id}))
            emit('deleted', props.comment)
            toast.success(t('Yorum silindi'))
        } catch (error) {
            toast.error(error)
        }
    }

    // ---- Yanıtlar (yalnızca ana yorumlarda) ----
    const replies = ref([])
    const nextRepliesUrl = ref(null)
    const repliesLoaded = ref(false)
    const repliesOpen = ref(false)
    const repliesLoading = ref(false)
    const repliesCount = ref(props.comment.replies_count ?? 0)

    const replying = ref(false)
    const replyPrefill = ref('')

    const fetchReplies = async (url = route('replies.show', {comment: props.comment.id})) => {
        repliesLoading.value = true

        try {
            const {data} = await axios.get(url)
            const known = new Set(replies.value.map(reply => reply.id))
            replies.value = [...replies.value, ...data.data.filter(reply => !known.has(reply.id))]
            nextRepliesUrl.value = data.next_page_url
            repliesLoaded.value = true
        } catch (error) {
            toast.error(error)
        } finally {
            repliesLoading.value = false
        }
    }

    const toggleReplies = () => {
        repliesOpen.value = !repliesOpen.value

        if (repliesOpen.value && !repliesLoaded.value) {
            fetchReplies()
        }
    }

    const openReplyForm = (prefill = '') => {
        if (!requireAuth()) {
            return
        }

        replyPrefill.value = prefill
        replying.value = true
    }

    const storeReply = async text => {
        try {
            const {data} = await axios.post(route('comments.store', {video: props.video.id}), {
                text,
                comment_id: props.comment.id,
            })

            replies.value = [...replies.value, data]
            repliesCount.value++
            repliesOpen.value = true
            replying.value = false
        } catch (error) {
            toast.error(error)
            throw error
        }
    }

    const removeReply = reply => {
        replies.value = replies.value.filter(item => item.id !== reply.id)
        repliesCount.value--
    }

    // Yanıtlanan kişinin @adı kutuya eklenir (kendi yorumuna yanıtta eklenmez)
    const mention = computed(() => author.value && !canEdit.value ? `@${author.value.identifier} ` : '')

    const onReplyClick = () => props.isReply
        ? emit('reply', mention.value)
        : openReplyForm(mention.value)

    // ---- Canlı güncelleme: başkalarının bu yoruma yanıtları ----
    const stopListening = props.isReply ? () => {} : listen(`videos.${props.video.id}.comments`, 'comments.changed', event => {
        if (event.parent_id !== props.comment.id || event.user_id === userId.value) return

        if (event.action === 'created') {
            repliesCount.value++
            // Yanıtlar açıksa ve hepsi yüklüyse yeni yanıt da gelsin
            if (repliesOpen.value && repliesLoaded.value && !nextRepliesUrl.value) fetchReplies()
        } else if (event.action === 'deleted') {
            replies.value = replies.value.filter(reply => reply.id !== event.comment_id)
            repliesCount.value = Math.max(0, repliesCount.value - 1)
        }
    })

    onBeforeUnmount(stopListening)
</script>

<template>
<article class="flex gap-3">
    <Link v-if="authorUrl" :href="authorUrl" class="shrink-0 rounded-full">
        <Avatar :src="author.channel_photo_url" :name="author.name" :size="isReply ? 'sm' : 'md'"/>
    </Link>

    <div class="min-w-0 flex-1">
        <p v-if="comment.pinned_at && !isReply" class="mb-1 flex items-center gap-1.5 text-xs text-fg-muted">
            <Pin class="size-3.5"/> {{ $t(':name tarafından sabitlendi', {name: video.channel.name}) }}
        </p>
        <div class="flex items-start gap-2">
            <p class="min-w-0 flex-1 text-xs">
                <Link v-if="authorUrl" :href="authorUrl"
                      :class="isVideoOwner ? 'rounded-full bg-muted-strong px-2 py-0.5' : ''"
                      class="font-semibold text-fg hover:text-fg-muted">
                    @{{ author.identifier }}
                </Link>
                <span class="ml-1.5 text-fg-muted">
                    {{ comment.comment_created_at }}<template v-if="edited"> ({{ $t('düzenlendi') }})</template>
                </span>
            </p>

            <DropdownMenuRoot v-if="(canEdit || canDelete || canReport || (canModerate && !isReply)) && !editing">
                <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="icon-sm" class="-mt-1.5 -mr-2" :aria-label="$t('Yorum işlemleri')">
                        <MoreVertical class="size-4"/>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuPortal>
                    <DropdownMenuContent align="end" :side-offset="4"
                                         class="z-50 min-w-40 rounded-xl border border-line bg-surface-raised p-1 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
                        <DropdownMenuItem v-if="canModerate && !isReply" @select="emit('toggle-pin', comment)"
                                          class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-muted">
                            <template v-if="comment.pinned_at"><PinOff class="size-4 text-fg-muted"/> {{ $t('Sabitlemeyi kaldır') }}</template>
                            <template v-else><Pin class="size-4 text-fg-muted"/> {{ $t('Sabitle') }}</template>
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="canEdit" @select="editing = true"
                                          class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-muted">
                            <Pencil class="size-4 text-fg-muted"/> {{ $t('Düzenle') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="canDelete" @select="confirmDelete = true"
                                          class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm text-red-600 outline-none data-highlighted:bg-muted dark:text-red-400">
                            <Trash2 class="size-4"/> {{ $t('Sil') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="canReport" @select="openReport"
                                          class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-muted">
                            <Flag class="size-4 text-fg-muted"/> {{ $t('Şikayet et') }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenuPortal>
            </DropdownMenuRoot>
        </div>

        <CommentForm v-if="editing" class="mt-2" :avatar="false" always-expanded autofocus
                     :initial-text="content" :submit-label="$t('Kaydet')" :placeholder="$t('Yorumunuzu düzenleyin')"
                     :submit="update" @cancel="editing = false"/>
        <p v-else class="mt-1 text-sm leading-relaxed break-words whitespace-pre-line">
            <RichText :text="content" :duration="video.duration"/>
        </p>

        <div v-if="!editing" class="mt-1 -ml-2 flex items-center gap-1">
            <VoteButtons :entity-id="comment.id" :summary="comment"/>

            <!-- Kalp: video sahibi bırakır, herkes görür -->
            <Button v-if="canModerate" variant="ghost" size="icon-sm" :aria-pressed="hearted"
                    :aria-label="hearted ? $t('Kalbi kaldır') : $t('Kalp bırak')" :title="hearted ? $t('Kalbi kaldır') : $t('Kalp bırak')"
                    @click="toggleHeart">
                <Heart class="size-4" :class="hearted && 'fill-red-500 text-red-500'"/>
            </Button>
            <span v-else-if="hearted" class="relative mx-1.5 inline-flex" :title="$t('♥ :name tarafından', {name: video.channel.name})">
                <Avatar :src="video.channel.channel_photo_url" :name="video.channel.name" size="xs"/>
                <Heart class="absolute -right-1.5 -bottom-1 size-3.5 fill-red-500 text-red-500"/>
                <span class="sr-only">{{ $t('Kanal sahibi kalp bıraktı') }}</span>
            </span>

            <Button variant="ghost" size="sm" class="text-xs" @click="onReplyClick">{{ $t('Yanıtla') }}</Button>
        </div>

        <!-- Ana yoruma yanıt formu -->
        <CommentForm v-if="replying" :key="replyPrefill" class="mt-2" avatar-size="sm" always-expanded autofocus
                     :initial-text="replyPrefill" :placeholder="$t('Yanıt ekleyin...')" :submit-label="$t('Yanıtla')"
                     :submit="storeReply" @cancel="replying = false"/>

        <!-- Yanıtlar -->
        <template v-if="!isReply && repliesCount > 0">
            <button type="button" @click="toggleReplies"
                    class="mt-1 -ml-3 inline-flex h-9 items-center gap-2 rounded-full px-3 text-sm font-semibold text-accent hover:bg-accent-soft">
                <ChevronUp v-if="repliesOpen" class="size-4"/>
                <ChevronDown v-else class="size-4"/>
                {{ $tc(':count yanıt', repliesCount) }}
            </button>

            <div v-if="repliesOpen" class="mt-2 space-y-4">
                <CommentItem v-for="reply in replies" :key="reply.id"
                             :comment="reply" :video="video" is-reply
                             @deleted="removeReply"
                             @reply="openReplyForm"/>

                <div v-if="repliesLoading" class="flex items-center gap-2 text-sm text-fg-muted">
                    <span class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"></span>
                    {{ $t('Yükleniyor...') }}
                </div>
                <button v-else-if="nextRepliesUrl" type="button" @click="fetchReplies(nextRepliesUrl)"
                        class="-ml-3 inline-flex h-9 items-center gap-2 rounded-full px-3 text-sm font-semibold text-accent hover:bg-accent-soft">
                    {{ $t('Diğer yanıtları göster') }}
                </button>
            </div>
        </template>
    </div>

    <AlertDialogRoot v-model:open="confirmDelete">
        <AlertDialogPortal>
            <AlertDialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
            <AlertDialogContent class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out">
                <AlertDialogTitle class="text-lg font-bold">{{ $t('Yorum silinsin mi?') }}</AlertDialogTitle>
                <AlertDialogDescription class="mt-2 text-sm text-fg-muted">
                    <template v-if="!isReply && repliesCount">{{ $tc('Bu işlem geri alınamaz. Yoruma verilen :count yanıt da silinecek.', repliesCount) }}</template><template v-else>{{ $t('Bu işlem geri alınamaz.') }}</template>
                </AlertDialogDescription>
                <div class="mt-6 flex justify-end gap-2">
                    <AlertDialogCancel as-child>
                        <Button variant="ghost">{{ $t('Vazgeç') }}</Button>
                    </AlertDialogCancel>
                    <AlertDialogAction as-child>
                        <Button variant="danger" @click="destroy">{{ $t('Sil') }}</Button>
                    </AlertDialogAction>
                </div>
            </AlertDialogContent>
        </AlertDialogPortal>
    </AlertDialogRoot>

    <ReportDialog v-if="canReport" v-model:open="reportOpen" type="comment" :id="comment.id"/>
</article>
</template>
