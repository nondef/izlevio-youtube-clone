<script setup>
    import {onBeforeUnmount, onMounted, ref} from "vue";
    import {useFormattedDuration} from "@Composables/useFormattedDuration.js";

    // Kartın üzerine gelince sessiz önizleme; en düşük kalitede oynar
    const props = defineProps({
        src: {
            type: String,
            required: true,
        },
        duration: Number,
    })

    const videoElement = ref(null)
    const playing = ref(false)
    const remaining = ref(props.duration ?? 0)

    let hls = null
    let destroyed = false

    onMounted(async () => {
        const video = videoElement.value

        if (video.canPlayType('application/vnd.apple.mpegurl')) {
            // Safari HLS'i yerel olarak oynatır
            video.src = props.src
        } else {
            // hls.js yalnızca önizleme gerekince yüklenir
            const {default: Hls} = await import("hls.js")
            if (destroyed || !Hls.isSupported()) return

            hls = new Hls({startLevel: 0, capLevelToPlayerSize: true, maxBufferLength: 10})
            hls.loadSource(props.src)
            hls.attachMedia(video)
        }

        video.play().catch(() => {})
    })

    const onTimeUpdate = () => {
        const video = videoElement.value
        // Önizleme kapanırken son bir olay gelebilir
        if (!video) return
        remaining.value =Math.max(0, (video.duration || props.duration || 0) - video.currentTime)
    }

    onBeforeUnmount(() => {
        destroyed = true
        hls?.destroy()
    })
</script>

<template>
<div class="absolute inset-0 bg-black transition-opacity duration-300" :class="playing ? 'opacity-100' : 'opacity-0'">
    <video ref="videoElement" muted playsinline loop class="size-full object-cover"
           @playing="playing = true" @timeupdate="onTimeUpdate"></video>
    <span v-if="playing && remaining"
          class="absolute right-2 bottom-2 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
        {{ useFormattedDuration(remaining) }}
    </span>
</div>
</template>
