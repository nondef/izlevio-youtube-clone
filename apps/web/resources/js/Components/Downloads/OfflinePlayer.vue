<script setup>
    import {onBeforeUnmount, onMounted, ref} from "vue";
    import Plyr from "plyr";
    import Hls from "hls.js";
    import "plyr/dist/plyr.css";
    import "../../../css/player.css";
    import {plyrBaseOptions} from "@Config/plyr.js";

    // İndirilen kalitenin listesi (ses ayrıysa, kaliteyi ve sesi birlikte gösteren küçük ana liste)
    // oynatılır; listeler ve parçalar public/sw.js ile önbellekten gelir
    const props = defineProps({
        download: {
            type: Object,
            required: true,
        },
    })

    const videoElement = ref(null)
    const failed = ref(false)

    let player = null
    let hls = null

    const options = {...plyrBaseOptions, settings: ['speed'], autoplay: true}

    onMounted(() => {
        if (!Hls.isSupported()) {
            // Safari HLS'i yerel olarak oynatır (eski indirmelerde nativeUrl yok)
            videoElement.value.src = props.download.nativeUrl ?? props.download.playlistUrl
            player = new Plyr(videoElement.value, options)
            return
        }

        hls = new Hls()
        hls.loadSource(props.download.playlistUrl)
        hls.attachMedia(videoElement.value)
        hls.on(Hls.Events.ERROR, (_, data) => data.fatal && (failed.value = true))
        player = new Plyr(videoElement.value, options)
    })

    onBeforeUnmount(() => {
        player?.destroy()
        hls?.destroy()
    })
</script>

<template>
<div class="video-player relative aspect-video w-full overflow-hidden bg-black sm:rounded-2xl">
    <video ref="videoElement" playsinline :poster="download.thumbnail" class="size-full"></video>

    <div v-if="failed" class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-black/80 p-6 text-center text-white">
        <p class="font-semibold">{{ $t('Video oynatılamadı') }}</p>
        <p class="max-w-sm text-sm text-white/70">{{ $t('İndirilen dosyalar tarayıcı tarafından silinmiş olabilir. Videoyu kaldırıp yeniden indirin.') }}</p>
    </div>
</div>
</template>

