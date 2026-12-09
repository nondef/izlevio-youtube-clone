<script setup>
    import {computed, watch} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {Check, CircleAlert, Upload} from "@lucide/vue";
    import {PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger} from "reka-ui";
    import UploadList from "./UploadList.vue";
    import {useUploadManager} from "@Composables/useUploadManager.js";

    // Ana sitede kullanılan küçük gösterge: üst barda ilerleme halkası, tıklanınca liste
    const {uploads, busy, canClose, failedCount, summary, overallProgress, clearFinished, restore} = useUploadManager()
    const page = usePage()

    // Sayfa yenilendiyse liste geri kurulur
    watch(() => page.props.auth?.user?.id, () => restore(page.props.auth), {immediate: true})

    // Halka çizimi (yarıçap 15, çevre ≈ 94.2)
    const circumference = 2 * Math.PI * 15
    const dashOffset = computed(() => circumference * (1 - overallProgress.value / 100))
</script>

<template>
<PopoverRoot v-if="uploads.length">
    <PopoverTrigger :aria-label="busy ? `${summary}, %${overallProgress}, ayrıntıları göster` : `${summary}, ayrıntıları göster`"
                    :class="busy ? 'pr-3 pl-1' : ''"
                    class="inline-flex h-10 min-w-10 items-center justify-center gap-1.5 rounded-full hover:bg-muted">
        <span class="relative flex size-9 shrink-0 items-center justify-center">
            <svg viewBox="0 0 36 36" class="absolute inset-0 -rotate-90" aria-hidden="true">
                <circle cx="18" cy="18" r="15" fill="none" class="stroke-muted-strong" stroke-width="3"/>
                <circle cx="18" cy="18" r="15" fill="none" stroke-width="3" stroke-linecap="round"
                        :class="busy ? 'stroke-accent' : failedCount ? 'stroke-red-500' : 'stroke-emerald-500'"
                        :stroke-dasharray="circumference" :stroke-dashoffset="busy ? dashOffset : 0"
                        class="transition-[stroke-dashoffset] duration-300"/>
            </svg>
            <Upload v-if="busy" class="relative size-4"/>
            <CircleAlert v-else-if="failedCount" class="relative size-4 text-red-600 dark:text-red-400"/>
            <Check v-else class="relative size-4 text-emerald-600 dark:text-emerald-400"/>
        </span>
        <!-- Yükleme sürerken yükleme, sonra işleme yüzdesi -->
        <span v-if="busy" class="text-sm font-medium tabular-nums" aria-hidden="true">%{{ overallProgress }}</span>
    </PopoverTrigger>

    <PopoverPortal>
        <PopoverContent align="end" :side-offset="8"
                        class="z-50 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-line bg-surface-raised shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <header class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                <h2 class="text-sm font-semibold" aria-live="polite">{{ summary }}</h2>
                <button v-if="canClose" type="button" @click="clearFinished" class="text-xs font-medium text-fg-muted hover:text-fg">
                    Temizle
                </button>
            </header>

            <UploadList/>

            <footer v-if="page.props.auth.channel" class="border-t border-line px-4 py-2.5">
                <Link :href="route('channel-dashboard.videos.index', {channel: page.props.auth.channel.id})"
                      class="text-sm font-medium text-accent hover:underline">
                    Stüdyoda içeriği aç
                </Link>
            </footer>
        </PopoverContent>
    </PopoverPortal>
</PopoverRoot>
</template>
