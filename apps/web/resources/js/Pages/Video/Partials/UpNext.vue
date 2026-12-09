<script setup>
    import {ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {useIntersectionObserver} from "@vueuse/core";
    import {useFormattedDuration} from "@Composables/useFormattedDuration.js";
    import {useCompactNumber} from "@Composables/useCompactNumber.js";
    import {useToast} from "@Composables/useToast.js";
    import WatchProgressBar from "@Components/WatchProgressBar.vue";
    import Switch from "@Components/ui/Switch.vue";
    import {playerPreferences} from "@Composables/usePlayerPreferences.js";
    import {markHero} from "@Composables/useViewTransition.js";

    const props = defineProps({
        videos: {
            type: Object,
            required: true,
        },
        // Liste modunda video bitince listedeki sıradaki açılır; anahtar gizlenir
        inQueue: Boolean,
    })

    const toast = useToast()
    const list = ref(props.videos)
    const loading = ref(false)
    const sentinel = ref(null)

    const loadMore = async () => {
        if (loading.value || !list.value.next_page_url) {
            return
        }

        loading.value = true

        try {
            const {data} = await axios.get(list.value.next_page_url)
            list.value = {...data.allVideo, data: [...list.value.data, ...data.allVideo.data]}
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), {rootMargin: '300px'})
</script>

<template>
<section aria-labelledby="up-next-title">
    <div class="mb-3 flex items-center justify-between gap-3">
        <h2 id="up-next-title" class="font-semibold">Sıradaki videolar</h2>
        <label v-if="!inQueue" class="flex cursor-pointer items-center gap-2 text-sm text-fg-muted">
            Otomatik oynat
            <Switch v-model="playerPreferences.autoplayNext" aria-label="Video bitince sıradakini otomatik oynat"/>
        </label>
    </div>

    <p v-if="list.data.length === 0" class="rounded-2xl bg-muted p-6 text-center text-sm text-fg-muted">
        Şimdilik başka video yok.
    </p>

    <ul v-else class="stagger space-y-3">
        <li v-for="item in list.data" :key="item.id">
            <Link :href="route('view', {v: item.id})" class="group flex gap-3 rounded-xl" data-hero-scope @click.capture="markHero">
                <div class="relative w-40 shrink-0 overflow-hidden rounded-lg bg-muted sm:w-44" data-hero>
                    <img :src="item.video_thumbnail" alt="" loading="lazy"
                         class="aspect-video w-full object-cover transition duration-300 group-hover:scale-105">
                    <span v-if="item.duration"
                          class="absolute right-1 bottom-1 rounded bg-black/80 px-1 py-px text-[11px] font-semibold text-white tabular-nums">
                        {{ useFormattedDuration(item.duration) }}
                    </span>
                    <WatchProgressBar :progress="item.watch_progress"/>
                </div>
                <div class="min-w-0 py-0.5">
                    <h3 class="line-clamp-2 text-sm leading-snug font-semibold group-hover:text-fg-muted">{{ item.title }}</h3>
                    <p class="mt-1 truncate text-xs text-fg-muted">{{ item.channel?.name }}</p>
                    <p class="text-xs text-fg-muted">
                        {{ useCompactNumber(item.view_count) }} görüntülenme · {{ item.video_created_at }}
                    </p>
                </div>
            </Link>
        </li>

        <template v-if="loading">
            <li v-for="n in 3" :key="`skeleton-${n}`" class="flex skeleton gap-3">
                <div class="aspect-video w-40 shrink-0 rounded-lg bg-muted sm:w-44"></div>
                <div class="flex-1 space-y-2 py-1">
                    <div class="h-3 w-11/12 rounded-full bg-muted"></div>
                    <div class="h-3 w-1/2 rounded-full bg-muted"></div>
                </div>
            </li>
        </template>
    </ul>

    <div ref="sentinel" aria-hidden="true"></div>
</section>
</template>
