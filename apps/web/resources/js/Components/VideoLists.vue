<script setup>
    import {computed, onBeforeUnmount, ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {useMediaQuery} from "@vueuse/core";
    import Avatar from "./ui/Avatar.vue";
    import VideoCardMenu from "./VideoCardMenu.vue";
    import VideoPreview from "./VideoPreview.vue";
    import WatchProgressBar from "./WatchProgressBar.vue";
    import {useFormattedDuration} from "@Composables/useFormattedDuration.js";
    import {useCompactNumber} from "@Composables/useCompactNumber.js";
    import {markHero} from "@Composables/useViewTransition.js";

    const props = defineProps({
        video: {},
        showPhoto: {
            type: Boolean
        },
        showChannelName: {
            type: Boolean
        },
        // ⋮ menüsü: daha sonra izle, listeye kaydet, indir, bağlantı
        menu: {
            type: Boolean,
            default: true,
        },
        // Üzerine gelince sessiz önizleme (yalnızca fareli cihazlarda)
        preview: Boolean,
    })

    const videoUrl = computed(() => route('view', {v: props.video.id}))
    const channelUrl = computed(() => props.video.channel
        ? route('channel.home', {identifier: props.video.channel.identifier})
        : null)

    // ---- Önizleme ----

    const canHover = useMediaQuery('(hover: hover) and (pointer: fine)')
    const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')
    const previewing = ref(false)
    let timer = null

    // Fare kısa bir süre kalınca başlar; kartların üzerinden geçerken boşuna yüklenmesin
    const startPreview = () => {
        if (!props.preview || !props.video.video_url || !canHover.value || reducedMotion.value) return
        timer = setTimeout(() => previewing.value = true, 600)
    }

    const stopPreview = () => {
        clearTimeout(timer)
        previewing.value = false
    }

    onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
<article class="group flex flex-col" data-hero-scope>
    <Link :href="videoUrl" class="relative block overflow-hidden rounded-xl bg-muted" tabindex="-1" aria-hidden="true" data-hero
          @mouseenter="startPreview" @mouseleave="stopPreview" @click.capture="markHero">
        <img :src="video.video_thumbnail"
             loading="lazy"
             alt=""
             class="aspect-video w-full object-cover transition duration-300 group-hover:scale-[1.03]">
        <span v-if="video.duration"
              class="absolute right-2 bottom-2 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
            {{ useFormattedDuration(video.duration) }}
        </span>
        <WatchProgressBar :progress="video.watch_progress"/>
        <VideoPreview v-if="previewing" :src="video.video_url" :duration="video.duration"/>
    </Link>

    <div class="mt-3 flex gap-3">
        <Link v-if="showPhoto && channelUrl" :href="channelUrl" class="shrink-0 rounded-full">
            <Avatar :src="video.channel.channel_photo_url" :name="video.channel.name"/>
        </Link>

        <div class="min-w-0 flex-1">
            <h3 class="line-clamp-2 leading-snug font-semibold">
                <Link :href="videoUrl" class="hover:text-fg-muted" @click.capture="markHero">{{ video.title }}</Link>
            </h3>
            <div class="mt-1 text-sm text-fg-muted">
                <Link v-if="showChannelName && channelUrl" :href="channelUrl" class="block truncate hover:text-fg">
                    {{ video.channel.name }}
                </Link>
                <p>
                    {{ useCompactNumber(video.view_count) }} görüntülenme
                    <span aria-hidden="true">·</span>
                    {{ video.video_created_at }}
                </p>
            </div>
        </div>

        <VideoCardMenu v-if="menu" :video="video" class="-mt-1 -mr-2"/>
    </div>
</article>
</template>
