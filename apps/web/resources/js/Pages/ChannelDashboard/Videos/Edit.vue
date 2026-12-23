<script setup>
    import {computed, ref} from "vue";
    import {Link, router, useForm} from "@inertiajs/vue3";
    import {useClipboard} from "@vueuse/core";
    import {ArrowLeft, BarChart3, Copy, ExternalLink, Eye, MessageSquare, RefreshCw, ThumbsUp, Trash2} from "@lucide/vue";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import Field from "@Components/ui/Field.vue";
    import ImagePicker from "@Components/Studio/ImagePicker.vue";
    import VisibilityPicker from "@Components/Studio/VisibilityPicker.vue";
    import VisibilityBadge from "@Components/Studio/VisibilityBadge.vue";
    import VideoThumbnail from "@Components/Studio/VideoThumbnail.vue";
    import TagInput from "@Components/Studio/TagInput.vue";
    import Button from "@Components/ui/Button.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import {formatCompactNumber, formatDuration} from "@Utils/format.js";
    import {useToast} from "@Composables/useToast.js";
    import {useTranscodeStatus} from "@Composables/useTranscodeStatus.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        video: Object,
        channel: Object,
        // [{value, label}]
        categories: Array,
    })

    const toast = useToast()
    const picker = ref(null)

    const form = useForm({
        title: props.video.title,
        description: props.video.description ?? '',
        is_published: props.video.is_published,
        category: props.video.category ?? '',
        tags: props.video.tags.map(tag => tag.name),
        thumbnail: null,
    })

    // Etiket alanlarının (tags.0, tags.1…) ilk hatası kutunun altında gösterilir
    const tagsError = computed(() => form.errors.tags
        ?? Object.entries(form.errors).find(([key]) => key.startsWith('tags.'))?.[1])

    const save = () => form
        // FormData boş dizi taşıyamaz; tüm etiketler silindiyse boş değer gider
        .transform(data => ({...data, tags: data.tags.length ? data.tags : '', _method: 'put'}))
        .post(route('channel-dashboard.videos.update', {video: props.video.id}), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.defaults({...form.data(), thumbnail: null})
                form.reset('thumbnail')
                picker.value?.reset()
                toast.success(t('Değişiklikler kaydedildi'))
            },
        })

    const discard = () => {
        form.reset()
        picker.value?.reset()
    }

    const watchUrl = route('view', {v: props.video.id})
    const {copy} = useClipboard({legacy: true})
    const copyLink = async () => {
        await copy(watchUrl)
        toast.success(t('Bağlantı kopyalandı'))
    }

    // Video hâlâ işleniyorsa durumu canlı takip et
    const {statusOf, retry, retrying} = useTranscodeStatus(() => [props.video])
    const transcode = computed(() => statusOf(props.video))
    const retryTranscode = () => retry(props.video.id)

    const confirmDelete = ref(false)
    const deleting = ref(false)
    const destroy = () => router.delete(route('channel-dashboard.videos.destroy', {channel: props.channel.id}), {
        data: {ids: [props.video.id], to_index: true},
        onStart: () => deleting.value = true,
        onSuccess: () => toast.success(t('Video silindi')),
        onFinish: () => deleting.value = false,
    })
</script>

<template>
<ChannelDashboard :head-title="$t('Video ayrıntıları')" :title="$t('Video ayrıntıları')">
    <template #actions>
        <Button variant="outline" :href="route('channel-dashboard.videos.analytics', {video: video.id})">
            <BarChart3 class="size-4"/> Analiz
        </Button>
        <Button variant="ghost" :disabled="!form.isDirty || form.processing" @click="discard">{{ $t('Değişiklikleri geri al') }}</Button>
        <Button :disabled="!form.isDirty" :loading="form.processing" @click="save">{{ $t('Kaydet') }}</Button>
    </template>

    <Link :href="route('channel-dashboard.videos.index', {channel: channel.id})"
          class="-mt-4 mb-6 inline-flex items-center gap-1.5 text-sm font-medium text-fg-muted hover:text-fg">
        <ArrowLeft class="size-4"/> {{ $t('Kanal içeriği') }}
    </Link>

    <form class="stagger grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_340px]" @submit.prevent="save">
        <div class="space-y-6">
            <section class="space-y-5 rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
                <h2 class="font-semibold">{{ $t('Ayrıntılar') }}</h2>
                <Field v-model="form.title" :label="$t('Başlık')" :maxlength="100" required :error="form.errors.title"
                       :placeholder="$t('Videonuzu anlatan bir başlık')" :hint="$t('İyi bir başlık izleyicilerin videonuzu bulmasını kolaylaştırır.')"/>
                <Field v-model="form.description" :label="$t('Açıklama')" multiline :rows="8" :maxlength="5000"
                       :error="form.errors.description" :placeholder="$t('İzleyicilere videonuzdan bahsedin')"/>
            </section>

            <section class="space-y-5 rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
                <div>
                    <h2 class="font-semibold">{{ $t('Kategori ve etiketler') }}</h2>
                    <p class="mt-1 text-sm text-fg-muted">{{ $t('İzleyicilerin videonuzu ana sayfadaki çiplerden ve etiket bağlantılarından bulmasını sağlar.') }}</p>
                </div>

                <div>
                    <label for="video-category" class="mb-1.5 block text-sm font-medium">{{ $t('Kategori') }}</label>
                    <select id="video-category" v-model="form.category" :aria-invalid="!!form.errors.category || undefined"
                            class="block h-11 w-full rounded-xl border border-line bg-canvas px-3.5 text-sm text-fg transition-[border-color,box-shadow] focus:border-accent focus:ring-3 focus:ring-accent/15 aria-invalid:border-red-500">
                        <option value="">{{ $t('Kategori yok') }}</option>
                        <option v-for="category in categories" :key="category.value" :value="category.value">
                            {{ category.label }}
                        </option>
                    </select>
                    <p v-if="form.errors.category" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ form.errors.category }}</p>
                </div>

                <TagInput v-model="form.tags" :label="$t('Etiketler')" :error="tagsError"
                          :hint="$t('Enter ya da virgülle ayırın. Etiketler izleme sayfasında #etiket olarak görünür.')"/>
            </section>

            <section class="rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
                <h2 class="font-semibold">{{ $t('Küçük resim') }}</h2>
                <p class="mt-1 text-sm text-fg-muted">{{ $t('Videonuzun içeriğini gösteren dikkat çekici bir resim seçin. 16:9 önerilir, en fazla 2 MB.') }}</p>
                <ImagePicker ref="picker" v-model="form.thumbnail" :current="video.video_thumbnail"
                             :error="form.errors.thumbnail" class="mt-4 max-w-md"/>
            </section>

            <section class="rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
                <h2 class="font-semibold">{{ $t('Görünürlük') }}</h2>
                <p class="mt-1 mb-4 text-sm text-fg-muted">{{ $t('Videonuzu kimlerin görebileceğini seçin.') }}</p>
                <p v-if="video.blocked_at" class="mb-4 rounded-xl bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400">
                    {{ $t('Bu video topluluk kuralları nedeniyle yönetim tarafından kaldırıldı. İzleyiciler göremez ve yeniden yayınlanamaz.') }}
                </p>
                <VisibilityPicker v-model="form.is_published"/>
            </section>

            <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-red-500/30 bg-red-500/5 p-5 sm:p-6">
                <div>
                    <h2 class="font-semibold">{{ $t('Videoyu sil') }}</h2>
                    <p class="mt-1 text-sm text-fg-muted">{{ $t('Video; yorumları ve beğenileriyle birlikte kalıcı olarak silinir.') }}</p>
                </div>
                <Button variant="danger" @click="confirmDelete = true"><Trash2 class="size-4"/> {{ $t('Sil') }}</Button>
            </section>
        </div>

        <!-- Önizleme -->
        <aside class="lg:sticky lg:top-24 lg:self-start">
            <div class="overflow-hidden rounded-2xl border border-line bg-surface shadow-card">
                <VideoThumbnail :src="transcode.video_thumbnail ?? video.video_thumbnail" :status="transcode.transcode_status"
                                icon-class="size-8" class="aspect-video">
                    <span v-if="transcode.duration ?? video.duration" class="absolute right-2 bottom-2 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
                        {{ formatDuration(transcode.duration ?? video.duration) }}
                    </span>
                </VideoThumbnail>
                <div class="space-y-4 p-4">
                    <div>
                        <p class="text-xs text-fg-muted">{{ $t('Video bağlantısı') }}</p>
                        <div class="mt-1 flex items-center gap-2">
                            <a :href="watchUrl" target="_blank" rel="noopener" class="min-w-0 truncate text-sm font-medium text-accent hover:underline">
                                {{ watchUrl.replace(/^https?:\/\//, '') }}
                            </a>
                            <Button variant="ghost" size="icon-sm" :aria-label="$t('Bağlantıyı kopyala')" @click="copyLink"><Copy class="size-4"/></Button>
                        </div>
                    </div>
                    <div>
                        <p class="text-xs text-fg-muted">{{ $t('Görünürlük') }}</p>
                        <VisibilityBadge class="mt-1" :video="{...video, ...transcode, is_published: form.is_published}"/>
                        <div v-if="transcode.transcode_status === 'failed'" class="mt-2 rounded-xl bg-red-500/10 p-3 text-xs">
                            <p class="text-fg-muted">{{ transcode.transcode_error }}</p>
                            <Button variant="outline" size="sm" class="mt-2" :loading="retrying.has(video.id)" @click="retryTranscode">
                                <RefreshCw class="size-3.5"/> Tekrar dene
                            </Button>
                        </div>
                    </div>
                    <dl class="grid grid-cols-3 gap-2 border-t border-line pt-4 text-center">
                        <div>
                            <dt class="flex items-center justify-center gap-1 text-xs text-fg-muted"><Eye class="size-3.5"/> {{ $t('İzlenme') }}</dt>
                            <dd class="mt-1 font-semibold tabular-nums">{{ formatCompactNumber(video.view_count) }}</dd>
                        </div>
                        <div>
                            <dt class="flex items-center justify-center gap-1 text-xs text-fg-muted"><ThumbsUp class="size-3.5"/> {{ $t('Beğeni') }}</dt>
                            <dd class="mt-1 font-semibold tabular-nums">{{ formatCompactNumber(video.up_votes_count) }}</dd>
                        </div>
                        <div>
                            <dt class="flex items-center justify-center gap-1 text-xs text-fg-muted"><MessageSquare class="size-3.5"/> {{ $t('Yorum') }}</dt>
                            <dd class="mt-1 font-semibold tabular-nums">{{ formatCompactNumber(video.comments_count) }}</dd>
                        </div>
                    </dl>
                    <Button variant="outline" class="w-full" :href="watchUrl">
                        <ExternalLink class="size-4"/> {{ $t('İzleme sayfasını aç') }}
                    </Button>
                </div>
            </div>
        </aside>
    </form>

    <ConfirmDialog v-model:open="confirmDelete" :loading="deleting" @confirm="destroy"
                   :title="$t('Video silinsin mi?')"
                   :description="$t('“:title” kalıcı olarak silinecek. Bu işlem geri alınamaz.', {title: video.title})"/>
</ChannelDashboard>
</template>
