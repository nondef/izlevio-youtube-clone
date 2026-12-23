<script setup>
    import {computed, ref, watch} from "vue";
    import {DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle} from "reka-ui";
    import {useClipboard} from "@vueuse/core";
    import {Code, Copy, Link2, Mail, MessageCircle, Send, Share, X} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import SegmentedControl from "@Components/ui/SegmentedControl.vue";
    import {playerTime} from "@Composables/usePlayerControl.js";
    import {formatDuration} from "@Utils/format.js";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        // {id, title, duration}
        video: {
            type: Object,
            required: true,
        },
    })

    const open = defineModel('open', {type: Boolean, default: false})

    const toast = useToast()
    const {copy} = useClipboard({legacy: true})

    const tab = ref('link')
    const tabs = [
        {value: 'link', label: t('Bağlantı'), icon: Link2},
        {value: 'embed', label: t('Yerleştir'), icon: Code},
    ]

    // ---- Başlangıç zamanı ----

    const startEnabled = ref(false)
    const startText = ref('0:00')

    // "1:23", "1:02:03" ya da "83" -> saniye; geçersizse null
    const parseTime = text => {
        const parts = text.trim().split(':')

        if (parts.length > 3 || !parts.every(part => /^\d+$/.test(part))) {
            return null
        }

        return parts.reduce((total, part) => total * 60 + Number(part), 0)
    }

    const startSeconds = computed(() => parseTime(startText.value))
    const startInvalid = computed(() => startEnabled.value
        && (startSeconds.value === null || (props.video.duration && startSeconds.value >= props.video.duration)))
    const start = computed(() => startEnabled.value && !startInvalid.value && startSeconds.value > 0 ? startSeconds.value : null)

    // Pencere her açılışta oynatıcının o anki zamanıyla başlar (kutu işaretsiz, YouTube'daki gibi)
    watch(open, value => {
        if (value) {
            tab.value = 'link'
            startEnabled.value = false
            startText.value = formatDuration(Math.floor(playerTime.value))
        }
    })

    // ---- Bağlantı ----

    const url = computed(() => route('view', {v: props.video.id, ...(start.value ? {t: start.value} : {})}))

    const copyLink = async () => {
        await copy(url.value)
        toast.success(t('Bağlantı kopyalandı'))
    }

    const encoded = computed(() => ({url: encodeURIComponent(url.value), title: encodeURIComponent(props.video.title)}))

    const targets = computed(() => [
        {label: 'WhatsApp', icon: MessageCircle, href: `https://wa.me/?text=${encoded.value.title}%20${encoded.value.url}`},
        {label: 'X', icon: X, href: `https://x.com/intent/post?url=${encoded.value.url}&text=${encoded.value.title}`},
        {label: 'Facebook', icon: Share, href: `https://www.facebook.com/sharer/sharer.php?u=${encoded.value.url}`},
        {label: 'Telegram', icon: Send, href: `https://t.me/share/url?url=${encoded.value.url}&text=${encoded.value.title}`},
        {label: t('E-posta'), icon: Mail, href: `mailto:?subject=${encoded.value.title}&body=${encoded.value.url}`},
    ])

    // Telefonlarda sistemin paylaşım menüsü
    const canShareNatively = typeof navigator !== 'undefined' && !!navigator.share
    const shareNatively = () => navigator.share({title: props.video.title, url: url.value}).catch(() => {})

    // ---- Yerleştirme ----

    const escapeAttribute = text => text.replace(/[&"<>]/g, char => ({'&': '&amp;', '"': '&quot;', '<': '&lt;', '>': '&gt;'})[char])

    const embedCode = computed(() => {
        const src = route('embed', {video: props.video.id, ...(start.value ? {start: start.value} : {})})

        return `<iframe width="560" height="315" src="${src}" title="${escapeAttribute(props.video.title)}" `
            + `frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>`
    })

    const copyEmbed = async () => {
        await copy(embedCode.value)
        toast.success(t('Yerleştirme kodu kopyalandı'))
    }
</script>

<template>
<DialogRoot v-model:open="open">
    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-1/2 left-1/2 z-50 flex max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 flex-col gap-4 overflow-y-auto rounded-2xl border border-line bg-surface-raised p-5 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <div class="flex items-center justify-between gap-3">
                <DialogTitle class="text-lg font-semibold">{{ $t('Paylaş') }}</DialogTitle>
                <DialogClose as-child>
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Kapat')">
                        <X class="size-4"/>
                    </Button>
                </DialogClose>
            </div>
            <DialogDescription class="sr-only">{{ $t('Videonun bağlantısını ya da yerleştirme kodunu paylaşın') }}</DialogDescription>

            <SegmentedControl v-model="tab" :options="tabs" :label="$t('Paylaşım türü')" size="sm"/>

            <!-- Bağlantı -->
            <template v-if="tab === 'link'">
                <div class="grid grid-cols-5 gap-2">
                    <a v-for="target in targets" :key="target.label" :href="target.href" target="_blank" rel="noopener"
                       class="flex flex-col items-center gap-1.5 rounded-xl py-2 text-xs text-fg-muted transition-colors hover:bg-muted hover:text-fg">
                        <span class="flex size-11 items-center justify-center rounded-full bg-muted">
                            <component :is="target.icon" class="size-5"/>
                        </span>
                        {{ target.label }}
                    </a>
                </div>

                <div class="flex items-center gap-2 rounded-xl border border-line bg-canvas p-1.5 pl-3.5">
                    <input :value="url" readonly :aria-label="$t('Video bağlantısı')"
                           class="min-w-0 flex-1 truncate border-0 bg-transparent p-0 text-sm text-fg focus:ring-0"
                           @focus="$event.target.select()">
                    <Button size="sm" @click="copyLink"><Copy class="size-4"/> {{ $t('Kopyala') }}</Button>
                </div>

                <Button v-if="canShareNatively" variant="secondary" class="w-full" @click="shareNatively">
                    <Share class="size-4"/> {{ $t('Diğer uygulamalarla paylaş') }}
                </Button>
            </template>

            <!-- Yerleştirme -->
            <template v-else>
                <textarea :value="embedCode" readonly rows="4" :aria-label="$t('Yerleştirme kodu')"
                          class="block w-full resize-none rounded-xl border border-line bg-canvas px-3.5 py-2.5 font-mono text-xs text-fg focus:border-accent focus:ring-3 focus:ring-accent/15"
                          @focus="$event.target.select()"></textarea>
                <Button class="w-full" @click="copyEmbed"><Copy class="size-4"/> {{ $t('Kodu kopyala') }}</Button>
            </template>

            <!-- Başlangıç zamanı: iki sekmede de geçerli -->
            <div class="border-t border-line pt-4">
                <label class="flex cursor-pointer items-center gap-3 text-sm">
                    <input v-model="startEnabled" type="checkbox" class="size-5 rounded accent-accent">
                    <span>{{ $t('Başlangıç') }}</span>
                    <input v-model="startText" :disabled="!startEnabled" inputmode="numeric" :aria-label="$t('Başlangıç zamanı')"
                           :aria-invalid="startInvalid || undefined"
                           class="h-8 w-24 rounded-lg border border-line bg-canvas px-2.5 text-sm tabular-nums text-fg focus:border-accent focus:ring-3 focus:ring-accent/15 disabled:opacity-50 aria-invalid:border-red-500"
                           @focus="startEnabled = true">
                </label>
                <p v-if="startInvalid" class="mt-1.5 text-xs text-red-600 dark:text-red-400">
                    {{ $t('Geçerli bir zaman girin, ör. 1:23 (video :duration uzunluğunda).', {duration: formatDuration(video.duration)}) }}
                </p>
            </div>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
