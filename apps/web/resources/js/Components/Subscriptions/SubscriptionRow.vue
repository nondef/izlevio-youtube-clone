<script setup>
    import {computed} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {BellRing} from "@lucide/vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import {useSubscription} from "@Composables/useSubscription.js";
    import {formatCompactNumber} from "@Utils/format.js";
    import {relativeTime} from "@Utils/date.js";

    const props = defineProps({
        // {id, name, identifier, description, channel_photo_url, subscriptions_count,
        //  videos_count, latest_video_at, user_subscription}
        channel: {
            type: Object,
            required: true,
        },
    })

    const page = usePage()
    const {subscribed, owner, count, processing, toggleSubscription} = useSubscription(props.channel, page.props.auth.user)

    const url = computed(() => route('channel.home', {identifier: props.channel.identifier}))

    const lastUpload = computed(() => relativeTime(props.channel.latest_video_at))
</script>

<template>
<article class="group relative flex items-center gap-4 py-4 sm:gap-6">
    <Link :href="url" class="shrink-0 rounded-full" tabindex="-1" aria-hidden="true">
        <Avatar :src="channel.channel_photo_url" :name="channel.name" size="xl"/>
    </Link>

    <div class="min-w-0 flex-1">
        <h3 class="truncate text-base font-semibold sm:text-lg">
            <Link :href="url" class="hover:text-fg-muted">{{ channel.name }}</Link>
        </h3>
        <p class="truncate text-xs text-fg-muted sm:text-sm">
            @{{ channel.identifier }} · {{ formatCompactNumber(count) }} abone · {{ channel.videos_count }} video
        </p>
        <p v-if="channel.description" class="mt-1 hidden line-clamp-2 text-sm text-fg-subtle sm:block">
            {{ channel.description }}
        </p>
        <p v-if="lastUpload" class="mt-1 text-xs text-fg-subtle">{{ $t('Son video :time', {time: lastUpload}) }}</p>
    </div>

    <!-- Kendi kanalında (ör. arama sonucunda) abone butonu yok -->
    <Button v-if="!owner" class="shrink-0" size="sm" :variant="subscribed ? 'secondary' : 'primary'"
            :disabled="processing" :aria-pressed="subscribed" @click="toggleSubscription">
        <BellRing v-if="subscribed" class="size-3.5"/>
        {{ subscribed ? $t('Abone olundu') : $t('Abone ol') }}
    </Button>
</article>
</template>
