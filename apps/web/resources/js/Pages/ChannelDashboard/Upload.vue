<script setup>
import { computed, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { CheckCircle2, CircleAlert, FileVideo, Info, RefreshCw, UploadCloud, X } from "@lucide/vue";
import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
import Field from "@Components/ui/Field.vue";
import VisibilityPicker from "@Components/Studio/VisibilityPicker.vue";
import VideoThumbnail from "@Components/Studio/VideoThumbnail.vue";
import Button from "@Components/ui/Button.vue";
import { useToast } from "@Composables/useToast.js";
import { useUploadManager } from "@Composables/useUploadManager.js";
import {t} from "@Utils/i18n.js";

const props = defineProps({
    channel: Object,
    maxSizeMb: Number,
})

// Video parça parça gönderildiği için PHP'nin yükleme sınırı burada rol oynamaz
const limitMb = computed(() => props.maxSizeMb)

const toast = useToast()
const manager = useUploadManager()

const dragging = ref(false)
const fileInput = ref(null)
const uploadError = ref('')

// Bu sayfada başlatılan yükleme. Yüklemeyi sayfa değil yükleme yöneticisi yapar;
// sayfadan ayrılınca yükleme sürer ve sağ alttaki panelde görünür.
const item = ref(null)

// 'select' -> 'uploading' -> 'details'
const step = computed(() => {
    if (!item.value || ['failed', 'canceled'].includes(item.value.state)) return 'select'
    return item.value.state === 'uploading' ? 'uploading' : 'details'
})

const humanSize = bytes => bytes >= 1024 ** 2
    ? `${(bytes / 1024 ** 2).toFixed(1).replace('.', ',')} MB`
    : `${Math.round(bytes / 1024)} KB`

// ---- 1. Dosya seçimi ve yükleme ----
const pick = file => {
    uploadError.value = ''

    if (!file) return

    if (file.type !== 'video/mp4' && !file.name.toLowerCase().endsWith('.mp4')) {
        uploadError.value = t('Yalnızca MP4 videolar yüklenebilir.')
        return
    }

    if (file.size > limitMb.value * 1024 * 1024) {
        uploadError.value = t('Video en fazla :limit MB olabilir. Seçilen dosya :size.', {limit: limitMb.value, size: humanSize(file.size)})
        return
    }

    item.value = manager.start(file, props.channel.id)
}

const cancelUpload = () => manager.cancel(item.value)

// Yükleme başarısız olursa seçim ekranına hata mesajıyla dönülür
watch(() => item.value?.state, state => {
    if (state === 'failed') {
        uploadError.value = item.value.error
        // Bağlantı koptuysa yükleme paneldeki "Devam et" ile sürdürülebilir; diğerleri kaldırılır
        if (!item.value.uploadId) manager.dismiss(item.value)
    }
    if (state === 'canceled') manager.dismiss(item.value)
})

// ---- 2. Ayrıntılar ve işleme durumu ----
const video = computed(() => item.value?.video)
const status = computed(() => item.value?.transcode ?? {})
const retrying = ref(false)

const form = useForm({ title: '', description: '', is_published: false })

// Yükleme bitince ayrıntılar formu videonun başlığıyla dolar
watch(video, value => {
    if (!value) return
    form.defaults({ title: value.title, description: '', is_published: false })
    form.reset()
})

const retryTranscode = async () => {
    retrying.value = true
    await manager.retryTranscode(item.value)
    retrying.value = false
}

const save = () => form.put(route('channel-dashboard.videos.update', { video: video.value.id }), {
    onSuccess: () => {
        item.value.video = { ...item.value.video, title: form.title }
        toast.success(form.is_published ? t('Video yayınlandı') : t('Video gizli olarak kaydedildi'))
        router.visit(route('channel-dashboard.videos.index', { channel: props.channel.id }))
    },
})
</script>

<template>
    <ChannelDashboard :head-title="$t('Video yükle')" :title="$t('Video yükle')"
                      :description="step === 'details' ? $t('Video yüklendi. Ayrıntıları ekleyip yayınlayın.') : $t('MP4 biçiminde, en fazla :limit MB.', {limit: limitMb})">

        <!-- 1. Seçim -->
        <div v-if="step === 'select'"
             @dragover.prevent="dragging = true" @dragleave.self="dragging = false"
             @drop.prevent="dragging = false; pick($event.dataTransfer.files[0])"
             :class="dragging ? 'border-accent bg-accent-soft' : 'border-line bg-surface'"
             class="flex flex-col items-center justify-center rounded-3xl border-2 border-dashed px-6 py-20 text-center transition sm:py-28">
        <span class="flex size-20 items-center justify-center rounded-full bg-accent-soft text-accent">
            <UploadCloud class="size-10"/>
        </span>
            <h2 class="mt-6 text-xl font-semibold">{{ $t('Videonuzu buraya sürükleyin') }}</h2>
            <p class="mt-2 max-w-sm text-sm text-fg-muted">
                {{ $t('Video yayınlanana kadar gizli kalır. Yükledikten sonra başlık ve açıklama ekleyebilirsiniz.') }}
            </p>
            <Button class="mt-8" size="lg" @click="fileInput.click()">{{ $t('Dosya seç') }}</Button>
            <input ref="fileInput" type="file" accept="video/mp4,.mp4" class="sr-only" tabindex="-1"
                   @change="pick($event.target.files[0]); $event.target.value = ''">

            <p v-if="uploadError" role="alert"
               class="mt-6 flex items-center gap-2 rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-700 dark:text-red-400">
                <CircleAlert class="size-4 shrink-0"/>
                {{ uploadError }}
            </p>
        </div>

        <!-- 2. Yükleniyor -->
        <div v-else-if="step === 'uploading'"
             class="mx-auto max-w-xl rounded-3xl border border-line bg-surface shadow-card p-6 sm:p-8">
            <div class="flex items-center gap-4">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-muted"><FileVideo
                    class="size-6 text-fg-muted"/></span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">{{ item.fileName }}</p>
                    <p class="text-sm text-fg-muted">{{ humanSize(item.size) }} · {{ $t('Yükleniyor') }}</p>
                </div>
                <Button variant="ghost" size="icon" :aria-label="$t('Yüklemeyi iptal et')" @click="cancelUpload">
                    <X class="size-5"/>
                </Button>
            </div>
            <div class="mt-6 h-2 overflow-hidden rounded-full bg-muted" role="progressbar"
                 :aria-valuenow="item.progress" aria-valuemin="0" aria-valuemax="100" :aria-label="$t('Yükleme ilerlemesi')">
                <div class="h-full rounded-full bg-accent transition-[width] duration-300"
                     :style="{width: `${item.progress}%`}"></div>
            </div>
            <p class="mt-2 text-right text-sm font-medium tabular-nums">%{{ item.progress }}</p>
            <p class="mt-4 flex items-start gap-2 rounded-xl bg-muted p-3 text-sm text-fg-muted">
                <Info class="mt-0.5 size-4 shrink-0"/>
                {{ $t('Bu sayfadan ayrılabilir, sayfayı yenileyebilirsiniz; yükleme sağ alttaki panelde kaldığı yerden sürer.') }}
                {{ $t('Sekmeyi kapatırsanız siteyi yeniden açtığınızda devam eder.') }}
            </p>
        </div>

        <!-- 3. Ayrıntılar -->
        <form v-else class="stagger grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_340px]" @submit.prevent="save">
            <div class="space-y-6">
                <section class="space-y-5 rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
                    <h2 class="font-semibold">{{ $t('Ayrıntılar') }}</h2>
                    <Field v-model="form.title" :label="$t('Başlık')" :maxlength="100" required :error="form.errors.title"/>
                    <Field v-model="form.description" :label="$t('Açıklama')" multiline :rows="6" :maxlength="5000"
                           :error="form.errors.description" :placeholder="$t('İzleyicilere videonuzdan bahsedin')"/>
                </section>
                <section class="rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
                    <h2 class="font-semibold">{{ $t('Görünürlük') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-fg-muted">{{ $t('İşleme bittiğinde herkese açık videolar ana sayfada görünür.') }}</p>
                        
                    <VisibilityPicker v-model="form.is_published"/>
                </section>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="overflow-hidden rounded-2xl border border-line bg-surface shadow-card">
                    <VideoThumbnail :src="status.thumbnail" :status="status.status" icon-class="size-8"
                                    class="aspect-video"/>
                    <div class="p-4">
                        <p class="truncate text-sm font-medium">{{ item?.fileName }}</p>

                        <div v-if="status.status === 'ready'"
                             class="mt-3 flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-400">
                            <CheckCircle2 class="size-4"/>
                            {{ $t('İşleme tamamlandı') }}
                        </div>

                        <div v-else-if="status.status === 'failed'" class="mt-3 rounded-xl bg-red-500/10 p-3 text-sm">
                            <p class="font-semibold text-red-700 dark:text-red-400">{{ $t('Video işlenemedi') }}</p>
                            <p class="mt-1 text-fg-muted">{{ status.error }}</p>
                            <Button variant="outline" size="sm" class="mt-3" :loading="retrying"
                                    @click="retryTranscode">
                                <RefreshCw class="size-4"/>
                                {{ $t('Tekrar dene') }}
                            </Button>
                        </div>

                        <div v-else class="mt-3">
                            <div class="flex justify-between text-sm">
                            <span class="text-fg-muted">
                                {{ status.status !== 'processing' ? $t('Sırada bekliyor') : status.playable ? $t('İzlenebilir · diğer kaliteler işleniyor') : $t('İşleniyor') }}
                            </span>
                                <span class="font-medium tabular-nums">%{{ status.progress }}</span>
                            </div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
                                <div class="h-full rounded-full bg-accent transition-[width] duration-500"
                                     :style="{width: `${status.progress}%`}"></div>
                            </div>
                            <p class="mt-3 text-xs text-fg-muted">
                                {{ $t('Bu sayfayı kapatabilirsiniz; video sunucuda işlenmeye devam eder ve İçerik sayfasından durumunu takip edebilirsiniz.') }}
                                
                            </p>
                        </div>
                    </div>
                </div>

                <Button type="submit" class="w-full" size="lg" :loading="form.processing">
                    {{ form.is_published ? $t('Yayınla') : $t('Gizli olarak kaydet') }}
                </Button>
            </aside>
        </form>
    </ChannelDashboard>
</template>
