<script setup>
    import {Link} from "@inertiajs/vue3";
    import {Users} from "@lucide/vue";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import {formatCompactNumber} from "@Utils/format.js";
    import {intlLocale} from "@Utils/i18n.js";

    defineProps({
        channel: Object,
        subscribers: Object,
        total: Number,
    })

    const date = new Intl.DateTimeFormat(intlLocale, {day: 'numeric', month: 'long', year: 'numeric'})
</script>

<template>
<ChannelDashboard :head-title="$t('Aboneler')" :title="$t('Aboneler')"
                  :description="total ? $tc(':count kişi kanalınıza abone', total, {count: new Intl.NumberFormat(intlLocale).format(total)}) : $t('Kanalınıza abone olan kişiler')">

    <div v-if="subscribers.data.length === 0" class="flex flex-col items-center rounded-2xl border border-line bg-surface shadow-card px-6 py-20 text-center">
        <span class="flex size-14 items-center justify-center rounded-2xl bg-muted text-fg-muted"><Users class="size-7"/></span>
        <p class="mt-5 font-medium">{{ $t('Henüz aboneniz yok') }}</p>
        <p class="mt-1 max-w-sm text-sm text-fg-muted">{{ $t('Düzenli video yükleyin ve kanalınızı paylaşın; aboneleriniz burada listelenecek.') }}</p>
    </div>

    <template v-else>
        <ul class="stagger grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <li v-for="subscriber in subscribers.data" :key="subscriber.id">
                <component :is="subscriber.channel ? Link : 'div'"
                           :href="subscriber.channel ? route('channel.home', {identifier: subscriber.channel.identifier}) : undefined"
                           class="flex items-center gap-4 rounded-2xl border border-line bg-surface shadow-card p-4 transition hover:border-muted-strong">
                    <Avatar :src="subscriber.channel?.channel_photo_url" :name="subscriber.channel?.name ?? '?'" size="lg"/>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ subscriber.channel?.name ?? $t('Silinmiş kanal') }}</p>
                        <p v-if="subscriber.channel" class="truncate text-sm text-fg-muted">
                            @{{ subscriber.channel.identifier }} · {{ $tc(':count abone', subscriber.channel.subscriptions_count, {count: formatCompactNumber(subscriber.channel.subscriptions_count)}) }}
                        </p>
                        <p class="mt-1 text-xs text-fg-subtle" :title="date.format(new Date(subscriber.subscribed_at))">
                            {{ $t(':time abone oldu', {time: subscriber.subscribed_at_human}) }}
                        </p>
                    </div>
                </component>
            </li>
        </ul>

        <nav v-if="subscribers.last_page > 1" :aria-label="$t('Sayfalama')" class="mt-6 flex items-center justify-between text-sm">
            <p class="text-fg-muted">{{ subscribers.from }}–{{ subscribers.to }} / {{ subscribers.total }}</p>
            <div class="flex gap-2">
                <Link v-if="subscribers.prev_page_url" :href="subscribers.prev_page_url" preserve-scroll
                      class="rounded-lg border border-line px-3 py-1.5 font-medium hover:bg-muted">{{ $t('Önceki') }}</Link>
                <Link v-if="subscribers.next_page_url" :href="subscribers.next_page_url" preserve-scroll
                      class="rounded-lg border border-line px-3 py-1.5 font-medium hover:bg-muted">{{ $t('Sonraki') }}</Link>
            </div>
        </nav>
    </template>
</ChannelDashboard>
</template>
