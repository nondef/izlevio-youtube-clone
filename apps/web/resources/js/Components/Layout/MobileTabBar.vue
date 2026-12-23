<script setup>
import { computed } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import { Compass, House, LogIn, Plus, SquarePlay, User2, UserRound } from "@lucide/vue";
import {t} from "@Utils/i18n.js";

/*
 * Telefonlarda alt gezinme çubuğu: en çok kullanılan sayfalar başparmağın altında.
 * Tüm menü çekmecede (üst bardaki menü butonu) durmaya devam eder.
 * Yüksekliği --tabbar-h ile paylaşılır (app.css); sabit konumlu öğeler ona göre yükselir.
 */
const page = usePage()
const user = computed(() => page.props.auth.user)
const channel = computed(() => page.props.auth.channel)

const items = computed(() => {
    const list = [
        { label: t('Ana sayfa'), icon: House, href: route('home'), active: route().current('home') },
        { label: t('Kanallar'), icon: Compass, href: route('channels'), active: route().current('channels') },
    ]

    if (channel.value) {
        list.push(
            {
                label: t('Yükle'),
                icon: Plus,
                href: route('channel-dashboard.video.upload.index', { channel: channel.value.id }),
                primary: true,
            },
            {
                label: t('Abonelikler'),
                icon: SquarePlay,
                href: route('feed.subscriptions.index'),
                active: route().current('feed.subscriptions.index'),
            },
            {
                label: t('Siz'),
                icon: UserRound,
                href: route('feed.you.index'),
                active: route().current('feed.you.index'),
            },
        )
    } else if (user.value) {
        list.push({
            label: t('Hesap'),
            icon: User2,
            href: route('settings.index'),
            active: route().current('settings.*'),
        })
    } else {
        list.push({ label: t('Giriş yap'), icon: LogIn, href: route('login') })
    }

    return list
})
</script>

<template>
    <nav :aria-label="$t('Hızlı gezinme')"
         class="app-tabbar vt-app-tabbar fixed inset-x-0 bottom-0 z-40 border-t border-line bg-canvas/90 pb-[env(safe-area-inset-bottom)] backdrop-blur-md md:hidden">
        <ul class="mx-auto flex h-14 max-w-md items-stretch">
            <li v-for="item in items" :key="item.label" class="flex min-w-0 flex-1">
                <Link :href="item.href" :aria-current="item.active ? 'page' : undefined"
                      :aria-label="item.primary ? $t('Video yükle') : undefined"
                      :class="item.active ? 'text-fg' : 'text-fg-muted'"
                      class="group flex min-w-0 flex-1 flex-col items-center justify-center gap-1 text-[10px] leading-none font-medium transition-colors active:text-fg">
                    <!-- Yükle: çubuğun ortasında vurgulu ana eylem -->
                    <span v-if="item.primary"
                          class="flex h-9 w-12 items-center justify-center rounded-full bg-accent text-accent-fg shadow-button transition-[scale] group-active:scale-90">
                        <component :is="item.icon" class="size-5" stroke-width="2.25"/>
                    </span>
                    <template v-else>
                        <span :class="item.active && 'bg-accent-soft text-accent'"
                              class="flex h-7 w-12 items-center justify-center rounded-full transition-[background-color,scale] group-active:scale-90">
                            <component :is="item.icon" class="size-5" :stroke-width="item.active ? 2.25 : 2"/>
                        </span>
                        <span class="max-w-full truncate px-1">{{ item.label }}</span>
                    </template>
                </Link>
            </li>
        </ul>
    </nav>
</template>
