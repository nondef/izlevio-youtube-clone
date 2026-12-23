<script setup>
import { computed, ref } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import {
    Compass,
    House,
    SquarePlayIcon,
    ChevronDown,
    ChevronRight,
    SquareUserRound,
    RotateCcwClockIcon,
    Clock3Icon,
    User2,
    ListVideo,
    ThumbsUpIcon,
    Download
} from "@lucide/vue";
import Button from "../ui/Button.vue";
import Avatar from "@Components/ui/Avatar.vue";
import {t} from "@Utils/i18n.js";

defineProps({
    collapsed: Boolean,
})

const VISIBLE_SUBSCRIPTIONS = 7

const page = usePage()
const channel = computed(() => page.props.auth.channel)
const subscriptions = computed(() => page.props.auth.subscriptions ?? [])

const showAllSubscriptions = ref(false)
const visibleSubscriptions = computed(() => {
    return showAllSubscriptions.value ? subscriptions.value : subscriptions.value.slice(0, VISIBLE_SUBSCRIPTIONS)
})

const mainMenus = [
    { label: t('Ana sayfa'), icon: House, href: route('home'), active: route().current('home') },
    { label: t('Kanallar'), icon: Compass, href: route('channels'), active: route().current('channels') },
]

const userMenus = computed(() => {
    if (!channel.value) {
        return []
    }

    return [
        {
            label: t('Kanalım'),
            icon: SquareUserRound,
            href: route('channel.home', { identifier: channel.value.identifier }),
            active: route().current('channel.*', { identifier: channel.value.identifier }),
        },
        {
            label: t('İzleme geçmişi'),
            icon: Clock3Icon,
            href: route('feed.history.index'),
            active: route().current('feed.history.index'),
        },
        {
            label: t('Daha sonra izle'),
            icon: RotateCcwClockIcon,
            href: route('playlist.watchLater.index'),
            active: route().current('playlist.watchLater.index'),
        },
        {
            label: t('Beğendiğim videolar'),
            icon: ThumbsUpIcon,
            href: route('playlist.videos.like.index'),
            active: route().current('playlist.videos.like.index'),
        },
        {
            label: t('Oynatma listeleri'),
            icon: ListVideo,
            href: route('feed.playlists.index'),
            active: route().current('feed.playlists.index') || route().current('playlist.show'),
        },
        {
            label: t('İndirilenler'),
            icon: Download,
            href: route('feed.downloads.index'),
            active: route().current('feed.downloads.index'),
        },
        {
            label: t('Stüdyo'),
            icon: SquarePlayIcon,
            href: route('channel-dashboard.index', { channel: channel.value.id }),
            active: route().current('channel-dashboard.index'),
        },
        {
            label: t('Hesap'),
            icon: User2,
            href: route('settings.index'),
            active: route().current('settings.*')
        },
    ]
})

const isCurrentChannel = (identifier) => route().current('channel.*', { identifier })

function itemClass(active, collapsed) {
    return [
        collapsed ? 'flex-col gap-1.5 py-4 text-[10px] leading-none' : 'gap-4 px-3 py-2.5 text-sm',
        active ? 'bg-muted font-semibold text-fg' : 'text-fg-muted hover:bg-muted hover:text-fg',
    ]
}
</script>

<template>
    <nav :aria-label="$t('Ana menü')" :class="collapsed ? 'px-1 py-2' : 'p-3'">
        <!-- Ana menü -->
        <ul :class="collapsed ? 'space-y-1' : 'space-y-0.5'">
            <li v-for="item in mainMenus" :key="item.label">
                <Link :href="item.href" :aria-current="item.active ? 'page' : undefined"
                      :class="itemClass(item.active, collapsed)"
                      class="flex items-center rounded-xl text-center transition-colors">
                    <component :is="item.icon" class="size-5 shrink-0" :class="item.active && 'text-accent'"/>
                    {{ item.label }}
                </Link>
            </li>
        </ul>

        <!-- Abonelikler: mini görünümde gizli -->
        <template v-if="channel && !collapsed && subscriptions.length">
            <hr class="my-3 border-line">

            <Link :href="route('feed.subscriptions.index')"
                  :aria-current="route().current('feed.subscriptions.index') ? 'page' : undefined"
                  :class="route().current('feed.subscriptions.index') && 'bg-muted'"
                  class="group/section flex items-center gap-1.5 rounded-xl px-3 py-2.5 text-sm font-semibold text-fg transition-colors hover:bg-muted">
                {{ $t('Abonelikler') }}
                <ChevronRight class="size-4 text-fg-subtle transition-transform group-hover/section:translate-x-0.5"/>
            </Link>

            <ul class="space-y-0.5">
                <li v-for="sub in visibleSubscriptions" :key="sub.id">
                    <Link :href="route('channel.home', { identifier: sub.identifier })"
                          :aria-current="isCurrentChannel(sub.identifier) ? 'page' : undefined"
                          :class="itemClass(isCurrentChannel(sub.identifier), false)"
                          class="flex items-center rounded-xl transition-colors">
                        <Avatar :src="sub.channel_photo_url" :name="sub.name" size="xs"/>
                        <span class="min-w-0 flex-1 truncate text-left">{{ sub.name }}</span>
                    </Link>
                </li>

                <li v-if="subscriptions.length > VISIBLE_SUBSCRIPTIONS">
                    <button type="button" @click="showAllSubscriptions = !showAllSubscriptions"
                            :aria-expanded="showAllSubscriptions"
                            class="flex w-full items-center gap-4 rounded-xl px-3 py-2.5 text-sm text-fg-muted transition-colors hover:bg-muted hover:text-fg">
                        <ChevronDown class="size-5 shrink-0 transition-transform"
                                     :class="showAllSubscriptions && 'rotate-180'"/>
                        {{ showAllSubscriptions ? $t('Daha az göster') : $t('Daha fazla göster') }}
                    </button>
                </li>
            </ul>
        </template>

        <!-- Siz -->
        <template v-if="userMenus.length">
            <hr class="my-3 border-line" :class="collapsed && 'mx-3'">

            <Link :href="route('feed.you.index')"
                  :aria-current="route().current('feed.you.index') ? 'page' : undefined"
                  :class="[route().current('feed.you.index') && 'bg-muted', collapsed && 'justify-center px-0 text-xs']"
                  class="group/section flex items-center gap-1.5 rounded-xl px-3 py-2.5 text-sm font-semibold text-fg transition-colors hover:bg-muted">
                {{ $t('Siz') }}
                <ChevronRight class="size-4 text-fg-subtle transition-transform group-hover/section:translate-x-0.5"/>
            </Link>

            <ul :class="collapsed ? 'space-y-1' : 'space-y-0.5'">
                <li v-for="item in userMenus" :key="item.label">
                    <Link :href="item.href" :aria-current="item.active ? 'page' : undefined"
                          :class="itemClass(item.active, collapsed)"
                          class="flex items-center rounded-xl text-center transition-colors">
                        <component :is="item.icon" class="size-5 shrink-0" :class="item.active && 'text-accent'"/>
                        {{ item.label }}
                    </Link>
                </li>
            </ul>
        </template>

        <div v-if="!channel && !collapsed" class="mt-4 rounded-2xl border border-line bg-surface p-4 shadow-card">
            <p class="text-sm text-fg-muted">
                {{ $t('Videoları beğenmek, yorum yapmak ve kanallara abone olmak için giriş yapın.') }}
            </p>
            <Button :href="route('login')" size="sm" class="mt-3">{{ $t('Giriş yap') }}</Button>
        </div>
    </nav>
</template>
