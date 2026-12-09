<script setup>
    import {computed, ref, watch} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {BellRing} from "@lucide/vue";
    import Avatar from "./ui/Avatar.vue";
    import Button from "./ui/Button.vue";
    import {useSubscription} from "@Composables/useSubscription.js";
    import {useCompactNumber} from "@Composables/useCompactNumber.js";
    import {useFormattedDuration} from "@Composables/useFormattedDuration.js";
    import {relativeTime} from "@Composables/useRelativeTime.js";

    const props = defineProps({
        // {id, name, identifier, description, channel_photo_url, channel_cover_photo_url,
        //  subscriptions_count, videos_count, user_subscription, recent_videos}
        channel: {
            type: Object,
            required: true,
        },
    })

    const page = usePage()
    const {subscribed, owner, count, processing, toggleSubscription} = useSubscription(props.channel, page.props.auth.user)

    // Abone olunca zil sallanır (sayfa açılırken zaten aboneyse değil)
    const ring = ref(false)
    watch(subscribed, value => ring.value = value)

    const url = computed(() => route('channel.home', {identifier: props.channel.identifier}))
    const lastUpload = computed(() => relativeTime(props.channel.latest_video_at))
</script>

<template>
<article class="group relative flex flex-col overflow-hidden rounded-3xl border border-line bg-surface shadow-card transition hover:-translate-y-0.5 hover:border-muted-strong hover:shadow-xl">
    <!-- Kapak bandı -->
    <div class="relative h-24 overflow-hidden bg-muted">
        <img v-if="channel.channel_cover_photo_url" :src="channel.channel_cover_photo_url" alt="" loading="lazy"
             class="size-full object-cover transition duration-500 group-hover:scale-105">
        <div v-else class="size-full bg-[radial-gradient(ellipse_at_top_left,var(--accent),transparent_65%)]"></div>
        <div class="absolute inset-0 bg-linear-to-t from-surface/90 to-transparent"></div>
    </div>

    <div class="relative -mt-10 flex flex-1 flex-col px-5 pb-5">
        <div class="flex items-end justify-between gap-3">
            <Avatar :src="channel.channel_photo_url" :name="channel.name" size="xl-fixed"
                    class="ring-4 ring-surface transition-transform duration-300 group-hover:scale-105"/>

            <!-- Kartın tamamı tıklanabilir; buton onun üstünde kalır -->
            <Button v-if="!owner" size="sm" class="relative z-10 mb-1" :variant="subscribed ? 'secondary' : 'primary'"
                    :disabled="processing" :aria-pressed="subscribed" @click="toggleSubscription">
                <BellRing v-if="subscribed" class="size-3.5" :class="ring && 'animate-bell'" @animationend="ring = false"/>
                {{ subscribed ? 'Abone olundu' : 'Abone ol' }}
            </Button>
        </div>

        <h2 class="mt-3 truncate text-lg font-bold tracking-tight">
            <Link :href="url" class="after:absolute after:inset-0 focus-visible:outline-none">{{ channel.name }}</Link>
        </h2>
        <p class="truncate text-sm text-fg-muted">
            @{{ channel.identifier }} · {{ useCompactNumber(count) }} abone · {{ channel.videos_count }} video
        </p>
        <p class="mt-2 line-clamp-2 min-h-10 text-sm text-fg-muted">
            {{ channel.description || 'Bu kanal henüz bir açıklama eklememiş.' }}
        </p>

        <!-- Son videolar: kartın tamamı kanala gider, küçük resimler videoya (üstte kalır) -->
        <div class="mt-4 grid grid-cols-3 gap-1.5">
            <template v-for="index in 3" :key="index">
                <Link v-if="channel.recent_videos[index - 1]" :href="route('view', {v: channel.recent_videos[index - 1].id})"
                      class="group/video relative z-10 block overflow-hidden rounded-lg bg-muted"
                      :aria-label="channel.recent_videos[index - 1].title" :title="channel.recent_videos[index - 1].title">
                    <img :src="channel.recent_videos[index - 1].video_thumbnail" alt="" loading="lazy"
                         class="aspect-video w-full object-cover transition duration-300 group-hover/video:scale-105">
                    <span class="absolute inset-0 flex flex-col justify-end bg-linear-to-t from-black/85 via-black/40 to-transparent p-1.5 text-white opacity-0 transition-opacity group-hover/video:opacity-100 group-focus-visible/video:opacity-100">
                        <span class="line-clamp-2 text-[10px] leading-tight font-semibold">{{ channel.recent_videos[index - 1].title }}</span>
                        <span v-if="channel.recent_videos[index - 1].duration" class="mt-0.5 text-[10px] text-white/80 tabular-nums">
                            {{ useFormattedDuration(channel.recent_videos[index - 1].duration) }}
                        </span>
                    </span>
                </Link>
                <div v-else class="aspect-video rounded-lg bg-muted/60" aria-hidden="true"></div>
            </template>
        </div>
        <p v-if="lastUpload" class="mt-2 text-xs text-fg-subtle">Son video {{ lastUpload }}</p>
    </div>
</article>
</template>
