<script setup>
    import {computed, ref, watch} from "vue";
    import {CircleAlert, FileVideo, Loader2} from "@lucide/vue";

    /**
     * Stüdyodaki video küçük resmi. Video işlenirken (ya da küçük resim henüz yokken)
     * yer tutucu gösterir; işleme bitince gerçek görsele geçer.
     */
    const props = defineProps({
        src: String,
        // transcode_status; boşsa (eski videolar) hazır kabul edilir
        status: String,
        iconClass: {
            type: String,
            default: 'size-5',
        },
    })

    const broken = ref(false)
    watch(() => props.src, () => broken.value = false)

    const processing = computed(() => props.status && props.status !== 'ready' && props.status !== 'failed')
    const showImage = computed(() => props.src && !broken.value && !processing.value && props.status !== 'failed')
</script>

<template>
<div class="relative overflow-hidden bg-muted">
    <img v-if="showImage" :src="src" alt="" class="absolute inset-0 size-full object-cover" @error="broken = true">
    <div v-else class="absolute inset-0 flex items-center justify-center text-fg-subtle"
         :class="processing && 'animate-pulse'">
        <Loader2 v-if="processing" :class="iconClass" class="animate-spin" :aria-label="$t('İşleniyor')"/>
        <CircleAlert v-else-if="status === 'failed'" :class="iconClass" class="text-red-500" :aria-label="$t('İşlenemedi')"/>
        <FileVideo v-else :class="iconClass" aria-hidden="true"/>
    </div>
    <slot/>
</div>
</template>
