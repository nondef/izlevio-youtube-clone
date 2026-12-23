<script setup>
import { computed, ref } from "vue";
import { CircleCheck, Download } from "@lucide/vue";
import Button from "@Components/ui/Button.vue";
import DownloadDialog from "./DownloadDialog.vue";
import { canDownload } from "@Services/offlineDownloads.js";
import { useOfflineDownloads } from "@Composables/useOfflineDownloads.js";

const props = defineProps({
    video: {
        type: Object,
        required: true,
    },
})

const { downloads, active } = useOfflineDownloads()

const dialog = ref(null)
const saved = computed(() => downloads.value[props.video.id])
const progress = computed(() => active[props.video.id]?.progress)
const downloading = computed(() => progress.value !== undefined)
</script>

<template>
    <template v-if="canDownload(video)">
        <Button variant="secondary" aria-haspopup="dialog" @click="dialog.request()">
            <!-- İndirme sürerken buton ilerlemeyi gösterir -->
            <svg v-if="downloading" class="size-4 -rotate-90" viewBox="0 0 20 20" aria-hidden="true">
                <circle cx="10" cy="10" r="8" fill="none" stroke="currentColor" stroke-width="2.5" class="opacity-20"/>
                <circle cx="10" cy="10" r="8" fill="none" stroke="currentColor" stroke-width="2.5"
                        stroke-linecap="round" :stroke-dasharray="50.27" :stroke-dashoffset="50.27 * (1 - progress)"
                        class="text-accent transition-[stroke-dashoffset]"/>
            </svg>
            <CircleCheck v-else-if="saved" class="size-4"/>
            <Download v-else class="size-4"/>
            <span v-if="downloading" class="tabular-nums">%{{ Math.round(progress * 100) }}</span>
            <template v-else>{{ saved ? $t('İndirildi') : $t('İndir') }}</template>
        </Button>

        <DownloadDialog ref="dialog" :video="video"/>
    </template>
</template>
