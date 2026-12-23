<script setup>
    import {computed} from "vue";
    import {useClipboard} from "@vueuse/core";
    import {CalendarDays, Clapperboard, Copy, Eye, Link2, Users} from "@lucide/vue";
    import ChannelLayout from "./Partials/ChannelLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import {useToast} from "@Composables/useToast.js";
    import {intlLocale, t} from "@Utils/i18n.js";

    const props = defineProps({
        channel: Object,
    })

    const toast = useToast()
    const number = new Intl.NumberFormat(intlLocale)
    const joined = computed(() => new Intl.DateTimeFormat(intlLocale, {dateStyle: 'long'}).format(new Date(props.channel.created_at)))
    const channelUrl = route('channel.home', {identifier: props.channel.identifier})

    const {copy} = useClipboard({legacy: true})
    const copyLink = async () => {
        await copy(channelUrl)
        toast.success(t('Kanal bağlantısı kopyalandı'))
    }

    const facts = computed(() => [
        {icon: CalendarDays, label: t('Katılma tarihi'), value: joined.value},
        {icon: Users, label: t('Abone'), value: number.format(props.channel.subscriptions_count)},
        {icon: Clapperboard, label: t('Video'), value: number.format(props.channel.videos_count)},
        {icon: Eye, label: t('Toplam görüntülenme'), value: number.format(props.channel.total_views)},
    ])
</script>

<template>
<ChannelLayout :channel="channel" :head-title="`${channel.name} · ${$t('Hakkında')}`">
    <div class="stagger grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
        <section class="rounded-3xl border border-line bg-surface shadow-card p-6 sm:p-8" aria-labelledby="about-title">
            <h2 id="about-title" class="text-xl font-bold tracking-tight">{{ $t('Açıklama') }}</h2>
            <p v-if="channel.description" class="mt-4 leading-relaxed text-fg-muted whitespace-pre-line">{{ channel.description }}</p>
            <p v-else class="mt-4 text-fg-subtle italic">{{ $t('Bu kanal henüz bir açıklama eklememiş.') }}</p>
        </section>

        <aside class="stagger space-y-6">
            <section class="rounded-3xl border border-line bg-surface shadow-card p-6" aria-labelledby="stats-title">
                <h2 id="stats-title" class="font-bold">{{ $t('Kanal bilgileri') }}</h2>
                <dl class="mt-4 space-y-4">
                    <div v-for="fact in facts" :key="fact.label" class="flex items-center gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-muted text-fg-muted">
                            <component :is="fact.icon" class="size-4"/>
                        </span>
                        <div>
                            <dt class="text-xs text-fg-muted">{{ fact.label }}</dt>
                            <dd class="font-semibold tabular-nums">{{ fact.value }}</dd>
                        </div>
                    </div>
                </dl>
            </section>

            <section class="rounded-3xl border border-line bg-surface shadow-card p-6" aria-labelledby="share-title">
                <h2 id="share-title" class="flex items-center gap-2 font-bold"><Link2 class="size-4"/> {{ $t('Kanal bağlantısı') }}</h2>
                <div class="mt-3 flex items-center gap-2 rounded-xl bg-muted p-1 pl-3">
                    <span class="min-w-0 flex-1 truncate text-sm">{{ channelUrl.replace(/^https?:\/\//, '') }}</span>
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Bağlantıyı kopyala')" @click="copyLink"><Copy class="size-4"/></Button>
                </div>
            </section>
        </aside>
    </div>
</ChannelLayout>
</template>
