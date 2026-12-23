<script setup>
    import {computed, ref, watch} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {BellRing, TrendingUp} from "@lucide/vue";
    import Avatar from "./ui/Avatar.vue";
    import Button from "./ui/Button.vue";
    import {useSubscription} from "@Composables/useSubscription.js";
    import {formatCompactNumber} from "@Utils/format.js";
    import {relativeTime} from "@Utils/date.js";

    // Kanallar sayfasındaki raflar için küçük kanal kutusu
    const props = defineProps({
        // {id, user_id, name, identifier, channel_photo_url, subscriptions_count, latest_video_at, new_subscribers?, user_subscription}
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
<article class="group relative flex h-full flex-col items-center rounded-3xl border border-line bg-surface shadow-card p-5 text-center transition hover:border-muted-strong hover:shadow-lg">
    <Avatar :src="channel.channel_photo_url" :name="channel.name" size="xl-fixed"
            class="transition-transform duration-300 group-hover:scale-105"/>

    <h3 class="mt-3 w-full truncate font-bold">
        <Link :href="url" class="after:absolute after:inset-0 focus-visible:outline-none">{{ channel.name }}</Link>
    </h3>
    <p class="w-full truncate text-xs text-fg-muted">@{{ channel.identifier }} · {{ $tc(':count abone', count, {count: formatCompactNumber(count)}) }}</p>

    <p v-if="channel.new_subscribers" class="mt-2 flex items-center gap-1 text-xs font-semibold text-emerald-600 dark:text-emerald-400">
        <TrendingUp class="size-3.5"/> {{ $tc('Bu hafta +:count abone', channel.new_subscribers, {count: formatCompactNumber(channel.new_subscribers)}) }}
    </p>
    <p v-else-if="lastUpload" class="mt-2 text-xs text-fg-muted">{{ $t('Son video :time', {time: lastUpload}) }}</p>

    <!-- Buton kartın bağlantısının üstünde kalır; kutular eşit yükseklikte, buton hep altta -->
    <div v-if="!owner" class="relative z-10 mt-auto pt-4">
        <Button size="sm" :variant="subscribed ? 'secondary' : 'primary'"
                :disabled="processing" :aria-pressed="subscribed" @click="toggleSubscription">
            <BellRing v-if="subscribed" class="size-3.5" :class="ring && 'animate-bell'" @animationend="ring = false"/>
            {{ subscribed ? $t('Abone olundu') : $t('Abone ol') }}
        </Button>
    </div>
</article>
</template>
