<script setup>
    import {computed, ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {CheckCircle2, CornerDownRight, Heart, MessageSquareReply, Pin, PinOff, ThumbsUp, Trash2} from "@lucide/vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import RichText from "@Components/RichText.vue";
    import CommentForm from "@/Pages/Video/Partials/Comments/CommentForm.vue";
    import {useToast} from "@Composables/useToast.js";
    import {formatCompactNumber} from "@Utils/format.js";
    import {t} from "@Utils/i18n.js";

    // Stüdyo → Yorumlar satırı. Uçlar video sayfasındakilerle aynı (CommentController).
    const props = defineProps({
        comment: {
            type: Object,
            required: true,
        },
    })

    const emit = defineEmits(['removed', 'pinned'])

    const toast = useToast()

    const author = computed(() => props.comment.user?.channel)
    const isReply = computed(() => !!props.comment.comment_id)
    const answered = ref(props.comment.answered)
    const hearted = ref(!!props.comment.hearted_at)

    // ---- Yanıtla: yanıtlar tek seviye, yanıta yanıt aynı başlığa eklenir ----
    const replying = ref(false)
    const mention = computed(() => author.value ? `@${author.value.identifier} ` : '')

    const reply = async text => {
        try {
            await axios.post(route('comments.store', {video: props.comment.video_id}), {
                text,
                comment_id: props.comment.comment_id ?? props.comment.id,
            })
            replying.value = false
            answered.value = true
            toast.success(t('Yanıtınız gönderildi'))
        } catch (error) {
            toast.error(error)
            throw error
        }
    }

    // ---- Kalp ve sabitleme ----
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

    const togglePin = async () => {
        try {
            const {data} = await axios.put(route('comments.pin', {comment: props.comment.id}))
            emit('pinned', props.comment, data.pinned_at)
            toast.success(data.pinned_at ? t('Yorum videonun en üstüne sabitlendi') : t('Sabitleme kaldırıldı'))
        } catch (error) {
            toast.error(error)
        }
    }

    // ---- Sil ----
    const confirmDelete = ref(false)
    const deleting = ref(false)

    const destroy = async () => {
        deleting.value = true

        try {
            await axios.delete(route('comments.destroy', {comment: props.comment.id}))
            confirmDelete.value = false
            emit('removed', props.comment)
            toast.success(t('Yorum silindi'))
        } catch (error) {
            toast.error(error)
        } finally {
            deleting.value = false
        }
    }
</script>

<template>
<article class="flex flex-col gap-4 px-5 py-4 sm:flex-row sm:px-6">
    <div class="flex min-w-0 flex-1 gap-3">
        <Avatar :src="author?.channel_photo_url" :name="author?.name ?? '?'" size="md"/>

        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                <Link v-if="author" :href="route('channel.home', {identifier: author.identifier})" class="font-semibold hover:underline">
                    @{{ author.identifier }}
                </Link>
                <span class="text-fg-muted">{{ comment.comment_created_at }}</span>
                <span v-if="comment.pinned_at" class="inline-flex items-center gap-1 rounded-md bg-muted px-1.5 py-0.5 font-medium text-fg-muted">
                    <Pin class="size-3"/> Sabitlendi
                </span>
                <span v-if="answered" class="inline-flex items-center gap-1 rounded-md bg-emerald-500/12 px-1.5 py-0.5 font-medium text-emerald-700 dark:text-emerald-400">
                    <CheckCircle2 class="size-3"/> {{ $t('Yanıtladınız') }}
                </span>
            </p>

            <!-- Yanıtsa hangi yoruma yazıldığı -->
            <p v-if="isReply && comment.parent" class="mt-1 flex items-start gap-1 text-xs text-fg-subtle">
                <CornerDownRight class="mt-0.5 size-3 shrink-0"/>
                <span class="line-clamp-1">{{ $t('Yanıtladığı yorum: :content', {content: comment.parent.content}) }}</span>
            </p>

            <p class="mt-1 text-sm leading-relaxed break-words whitespace-pre-line">
                <RichText :text="comment.content" :duration="comment.video?.duration" :video-id="comment.video_id"/>
            </p>

            <div class="mt-2 -ml-2 flex flex-wrap items-center gap-1">
                <Button variant="ghost" size="sm" class="text-xs" @click="replying = !replying">
                    <MessageSquareReply class="size-4"/> {{ $t('Yanıtla') }}
                </Button>
                <span v-if="comment.replies_count" class="px-2 text-xs text-fg-muted">{{ $tc(':count yanıt', comment.replies_count) }}</span>
                <span class="flex items-center gap-1 px-2 text-xs text-fg-muted tabular-nums">
                    <ThumbsUp class="size-3.5"/> {{ formatCompactNumber(comment.up_votes_count ?? 0) }}
                </span>
                <Button variant="ghost" size="icon-sm" :aria-pressed="hearted"
                        :aria-label="hearted ? $t('Kalbi kaldır') : $t('Kalp bırak')" :title="hearted ? $t('Kalbi kaldır') : $t('Kalp bırak')"
                        @click="toggleHeart">
                    <Heart class="size-4" :class="hearted && 'fill-red-500 text-red-500'"/>
                </Button>
                <Button v-if="!isReply" variant="ghost" size="icon-sm"
                        :aria-label="comment.pinned_at ? $t('Sabitlemeyi kaldır') : $t('Videonun en üstüne sabitle')"
                        :title="comment.pinned_at ? $t('Sabitlemeyi kaldır') : $t('Videonun en üstüne sabitle')"
                        @click="togglePin">
                    <PinOff v-if="comment.pinned_at" class="size-4"/>
                    <Pin v-else class="size-4"/>
                </Button>
                <Button variant="ghost" size="icon-sm" :aria-label="$t('Yorumu sil')" :title="$t('Yorumu sil')" @click="confirmDelete = true">
                    <Trash2 class="size-4"/>
                </Button>
            </div>

            <CommentForm v-if="replying" class="mt-2" avatar-size="sm" always-expanded autofocus
                         :initial-text="mention" :placeholder="$t('Yanıt ekleyin...')" :submit-label="$t('Yanıtla')"
                         :submit="reply" @cancel="replying = false"/>
        </div>
    </div>

    <!-- Yorumun yapıldığı video -->
    <Link v-if="comment.video" :href="route('view', {v: comment.video_id})"
          class="flex shrink-0 items-start gap-3 sm:w-56 sm:flex-col sm:gap-2">
        <img :src="comment.video.video_thumbnail" alt="" class="aspect-video w-28 rounded-lg bg-muted object-cover sm:w-full">
        <span class="line-clamp-2 text-xs text-fg-muted hover:text-fg">{{ comment.video.title }}</span>
    </Link>

    <ConfirmDialog v-model:open="confirmDelete" :loading="deleting"
                   :title="$t('Yorum silinsin mi?')"
                   :description="comment.replies_count ? $tc('Bu işlem geri alınamaz. Yoruma verilen :count yanıt da silinecek.', comment.replies_count) : $t('Bu işlem geri alınamaz.')"
                   @confirm="destroy"/>
</article>
</template>
