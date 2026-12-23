<script setup>
    import {computed, ref, watch} from "vue";
    import {
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
    } from "reka-ui";
    import {Download, HardDrive, X} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import {useToast} from "@Composables/useToast.js";
    import {useAuthPrompt} from "@Composables/useAuthPrompt.js";
    import {fetchVariants} from "@Services/offlineDownloads.js";
    import {formatBytes} from "@Utils/format.js";
    import {useOfflineDownloads} from "@Composables/useOfflineDownloads.js";
    import {closestHeight} from "@Utils/video.js";
    import {downloadQuality} from "@Composables/usePlayerPreferences.js";
    import {t} from "@Utils/i18n.js";

    // Kalite seçme / ilerleme / indirilmiş penceresi. Açmak için request() çağrılır
    // (video sayfasındaki İndir butonu ve video kartı menüsü).
    const props = defineProps({
        video: {
            type: Object,
            required: true,
        },
    })

    const toast = useToast()
    const {requireAuth} = useAuthPrompt()
    const {downloads, active, download, cancel, remove} = useOfflineDownloads()

    const open = ref(false)
    const saved = computed(() => downloads.value[props.video.id])
    const progress = computed(() => active[props.video.id]?.progress)
    const downloading = computed(() => progress.value !== undefined)

    // ---- Kalite seçimi ----

    const variants = ref([])
    const selected = ref(null)
    const loadingVariants = ref(false)
    const freeBytes = ref(null)

    const loadOptions = async () => {
        loadingVariants.value = true

        try {
            variants.value = await fetchVariants(props.video)
            // Varsayılan 720p: kalite ile yer arasında iyi bir denge
            selected.value = variants.value.find(variant => variant.height <= 720) ?? variants.value.at(-1)

            const estimate = await navigator.storage?.estimate?.()
            freeBytes.value = estimate ? estimate.quota - estimate.usage : null
        } catch (error) {
            toast.error(t('İndirme seçenekleri alınamadı.'))
            open.value = false
        } finally {
            loadingVariants.value = false
        }
    }

    watch(open, value => value && !saved.value && !downloading.value && loadOptions())

    // Ayarlar → İndirmeler'de kalite seçildiyse sormadan indirilir
    const request = async () => {
        if (!requireAuth()) {
            return
        }

        if (downloadQuality.value === 'ask' || saved.value || downloading.value) {
            open.value = true
            return
        }

        try {
            const options = await fetchVariants(props.video)
            const height = closestHeight(options.map(variant => variant.height), Number(downloadQuality.value))
            start(options.find(variant => variant.height === height))
        } catch {
            toast.error(t('İndirme seçenekleri alınamadı.'))
        }
    }

    const start = async (variant = selected.value) => {
        open.value = false
        toast.success(t('İndirme başladı (:quality)', {quality: `${variant.height}p`}))

        try {
            await download(props.video, variant)
            if (downloads.value[props.video.id]) {
                toast.success(t('Video indirildi; İndirilenler\'den internetsiz izleyebilirsiniz'))
            }
        } catch (error) {
            toast.error(error.message)
        }
    }

    const stop = () => {
        cancel(props.video.id)
        open.value = false
        toast.success(t('İndirme iptal edildi'))
    }

    const destroy = async () => {
        await remove(props.video.id)
        open.value = false
        toast.success(t('İndirilen video silindi'))
    }

    const tooBig = variant => freeBytes.value !== null && variant.estimatedBytes > freeBytes.value

    defineExpose({request})
</script>

<template>
<DialogRoot v-model:open="open">
    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-5 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <div class="flex items-start justify-between gap-3">
                <DialogTitle class="text-lg font-semibold">
                    {{ saved ? $t('İndirildi') : downloading ? $t('İndiriliyor') : $t('Videoyu indir') }}
                </DialogTitle>
                <DialogClose as-child>
                    <Button variant="ghost" size="icon-sm" class="-mt-1 -mr-1" :aria-label="$t('Kapat')">
                        <X class="size-4"/>
                    </Button>
                </DialogClose>
            </div>

            <!-- İndirilmiş -->
            <template v-if="saved">
                <DialogDescription class="mt-1 text-sm text-fg-muted">
                    {{ $t('Bu video cihazınızda kayıtlı (:quality · :size).', {quality: `${saved.quality}p`, size: formatBytes(saved.size)}) }}
                    {{ $t('İnternet olmadan İndirilenler sayfasından izleyebilirsiniz.') }}
                </DialogDescription>
                <div class="mt-5 flex justify-end gap-2">
                    <Button variant="ghost" @click="destroy">{{ $t('Cihazdan sil') }}</Button>
                    <Button :href="route('feed.downloads.index')">{{ $t('İndirilenlere git') }}</Button>
                </div>
            </template>

            <!-- İndiriliyor -->
            <template v-else-if="downloading">
                <DialogDescription class="mt-1 text-sm text-fg-muted">
                    {{ $t('Başka sayfalara geçebilirsiniz; bu sekme açık kaldıkça indirme sürer.') }}
                </DialogDescription>
                <div class="mt-4 h-2 overflow-hidden rounded-full bg-muted" role="progressbar"
                     :aria-valuenow="Math.round(progress * 100)" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-full rounded-full bg-accent transition-[width]" :style="{width: `${progress * 100}%`}"></div>
                </div>
                <p class="mt-2 text-sm text-fg-muted tabular-nums">%{{ Math.round(progress * 100) }}</p>
                <div class="mt-4 flex justify-end">
                    <Button variant="ghost" @click="stop">{{ $t('İndirmeyi iptal et') }}</Button>
                </div>
            </template>

            <!-- Kalite seçimi -->
            <template v-else>
                <DialogDescription class="mt-1 text-sm text-fg-muted">
                    {{ $t('Video bu tarayıcıya kaydedilir ve internet olmadan izlenebilir.') }}
                </DialogDescription>

                <div v-if="loadingVariants" class="mt-4 space-y-2" role="status">
                    <div v-for="n in 3" :key="n" class="h-12 skeleton rounded-xl bg-muted"></div>
                    <span class="sr-only">{{ $t('Yükleniyor...') }}</span>
                </div>

                <fieldset v-else class="mt-4 space-y-2">
                    <legend class="sr-only">{{ $t('Kalite') }}</legend>
                    <label v-for="variant in variants" :key="variant.url"
                           class="flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 text-sm transition-colors"
                           :class="selected === variant ? 'border-accent bg-accent-soft' : 'border-line hover:bg-muted'">
                        <input v-model="selected" type="radio" name="quality" :value="variant" class="accent-accent">
                        <span class="font-semibold">{{ variant.height }}p</span>
                        <span v-if="variant.height >= 720" class="rounded bg-muted-strong px-1 text-[10px] font-bold">HD</span>
                        <span class="ml-auto text-fg-muted tabular-nums" :class="tooBig(variant) && 'text-red-600 dark:text-red-400'">
                            <template v-if="variant.estimatedBytes">~{{ formatBytes(variant.estimatedBytes) }}</template>
                        </span>
                    </label>
                </fieldset>

                <p v-if="freeBytes !== null" class="mt-3 flex items-center gap-1.5 text-xs text-fg-muted">
                    <HardDrive class="size-3.5"/>
                    {{ $t('Tarayıcıda kullanılabilir alan: :size', {size: formatBytes(freeBytes)}) }}
                </p>

                <div class="mt-5 flex justify-end gap-2">
                    <DialogClose as-child>
                        <Button variant="ghost">{{ $t('Vazgeç') }}</Button>
                    </DialogClose>
                    <Button :disabled="!selected || loadingVariants || tooBig(selected)" @click="start()">
                        <Download class="size-4"/>
                        {{ $t('İndir') }}
                    </Button>
                </div>
            </template>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
