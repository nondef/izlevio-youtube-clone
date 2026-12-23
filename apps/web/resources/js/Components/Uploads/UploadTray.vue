<script setup>
    import {ref} from "vue";
    import {CheckCircle2, ChevronDown, CircleAlert, Loader2, X} from "@lucide/vue";
    import UploadList from "./UploadList.vue";
    import {useUploadManager} from "@Composables/useUploadManager.js";

    // Stüdyoda kullanılan, sağ altta duran yükleme paneli
    const {uploads, busy, canClose, failedCount, summary, clearFinished} = useUploadManager()
    const collapsed = ref(false)
</script>

<template>
<Transition enter-from-class="translate-y-4 opacity-0" leave-to-class="translate-y-4 opacity-0"
            enter-active-class="transition duration-200" leave-active-class="transition duration-150">
    <section v-if="uploads.length" :aria-label="$t('Yüklemeler')"
             class="fixed right-4 bottom-4 z-40 w-[calc(100%-2rem)] max-w-sm overflow-hidden rounded-2xl border border-line bg-surface-raised shadow-pop sm:right-6 sm:bottom-6">
        <header class="flex items-center gap-2 bg-fg px-4 py-3 text-canvas">
            <Loader2 v-if="busy" class="size-4 shrink-0 animate-spin"/>
            <CircleAlert v-else-if="failedCount" class="size-4 shrink-0"/>
            <CheckCircle2 v-else class="size-4 shrink-0"/>
            <h2 class="flex-1 truncate text-sm font-semibold" aria-live="polite">{{ summary }}</h2>
            <button type="button" @click="collapsed = !collapsed" :aria-expanded="!collapsed"
                    :aria-label="collapsed ? $t('Yüklemeleri göster') : $t('Yüklemeleri gizle')"
                    class="rounded-full p-1 opacity-80 hover:opacity-100">
                <ChevronDown class="size-4 transition-transform" :class="collapsed && 'rotate-180'"/>
            </button>
            <button v-if="canClose" type="button" @click="clearFinished" :aria-label="$t('Paneli kapat')"
                    :title="busy ? $t('Kapat (işleme sunucuda sürer)') : $t('Kapat')"
                    class="rounded-full p-1 opacity-80 hover:opacity-100">
                <X class="size-4"/>
            </button>
        </header>

        <UploadList v-show="!collapsed"/>
    </section>
</Transition>
</template>
