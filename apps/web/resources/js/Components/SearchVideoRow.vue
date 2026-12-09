<script setup>
    import {computed, onBeforeUnmount, ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {useMediaQuery} from "@vueuse/core";
    import Avatar from "./ui/Avatar.vue";
    import Highlight from "./Highlight.vue";
    import VideoCardMenu from "./VideoCardMenu.vue";
    import VideoPreview from "./VideoPreview.vue";
    import WatchProgressBar from "./WatchProgressBar.vue";
    import {useFormattedDuration} from "@Composables/useFormattedDuration.js";
    import {useCompactNumber} from "@Composables/useCompactNumber.js";
    import {markHero} from "@Composables/useViewTransition.js";

    // Arama sonucu: geniş ekranda yatay satır, dar ekranda kart; aranan kelimeler vurgulu
    const props = defineProps({
        video: {
            type: Object,
            required: true,
        },
        query: String,
    })

    const videoUrl = computed(() => route('view', {v: props.video.id}))
    const channelUrl = computed(() => props.video.channel
        ? route('channel.home', {identifier: props.video.channel.identifier})
        : null)

    // Üzerine gelince önizleme (VideoLists ile aynı kurallar)
    const canHover = useMediaQuery('(hover: hover) and (pointer: fine)')
    const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')
    const previewing = ref(false)
    let timer = null

    const startPreview = () => {
        if (!props.video.video_url || !canHover.value || reducedMotion.value) return
        timer = setTimeout(() => previewing.value = true, 600)
    }

    const stopPreview = () => {
        clearTimeout(timer)
        previewing.value = false
    }

    onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
<article class="group flex flex-col gap-3 sm:flex-row sm:gap-4" data-hero-scope>
    <Link :href="videoUrl" class="relative block shrink-0 overflow-hidden rounded-xl bg-muted sm:w-80 lg:w-[22rem]"
          tabindex="-1" aria-hidden="true" data-hero @mouseenter="startPreview" @mouseleave="stopPreview" @click.capture="markHero">
        <img :src="video.video_thumbnail" loading="lazy" alt=""
             class="aspect-video w-full object-cover transition duration-300 group-hover:scale-[1.03]">
        <span v-if="video.duration"
              class="absolute right-2 bottom-2 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
            {{ useFormattedDuration(video.duration) }}
        </span>
        <WatchProgressBar :progress="video.watch_progress"/>
        <VideoPreview v-if="previewing" :src="video.video_url" :duration="video.duration"/>
    </Link>

    <div class="flex min-w-0 flex-1 gap-2">
        <div class="min-w-0 flex-1">
            <h3 class="line-clamp-2 leading-snug font-semibold sm:text-lg">
                <Link :href="videoUrl" class="hover:text-fg-muted" @click.capture="markHero"><Highlight :text="video.title" :query="query"/></Link>
            </h3>
            <p class="mt-1 text-xs text-fg-muted">
                {{ useCompactNumber(video.view_count) }} görüntülenme
                <span aria-hidden="true">·</span>
                {{ video.video_created_at }}
            </p>

            <Link v-if="channelUrl" :href="channelUrl" class="mt-2 flex w-fit items-center gap-2 text-xs text-fg-muted hover:text-fg sm:my-3">
                <Avatar :src="video.channel.channel_photo_url" :name="video.channel.name" size="xs"/>
                <Highlight :text="video.channel.name" :query="query"/>
            </Link>

            <p v-if="video.description" class="hidden line-clamp-2 text-xs text-fg-muted sm:block">
                <Highlight :text="video.description" :query="query"/>
            </p>
        </div>

        <VideoCardMenu :video="video" class="-mt-1 -mr-2"/>
    </div>
</article>
</template>
