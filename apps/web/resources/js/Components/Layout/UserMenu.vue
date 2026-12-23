<script setup>
    import {computed} from "vue";
    import {router, usePage} from "@inertiajs/vue3";
    import {LayoutDashboard, LogOut, Settings, SquareUserRound, Upload} from "@lucide/vue";
    import {
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuPortal,
        DropdownMenuRoot,
        DropdownMenuSeparator,
        DropdownMenuTrigger,
    } from "reka-ui";
    import Avatar from "../ui/Avatar.vue";
    import {t} from "@Utils/i18n.js";
    import {clearOfflineData} from "@Services/offlineDownloads.js";
    import {leavePrivateChannels} from "@Services/realtime.js";

    const page = usePage()
    const user = computed(() => page.props.auth.user)
    const channel = computed(() => page.props.auth.channel)

    // İndirilen videolar ve özel kanal abonelikleri bu tarayıcıyı kullanan bir sonraki kişiye kalmasın
    const logout = () => router.post(route('logout'), {}, {
        onSuccess: () => {
            leavePrivateChannels()
            clearOfflineData()
        },
    })

    const items = computed(() => channel.value ? [
        {label: t('Kanalım'), icon: SquareUserRound, href: route('channel.home', {identifier: channel.value.identifier})},
        {label: t('Kontrol paneli'), icon: LayoutDashboard, href: route('channel-dashboard.index', {channel: channel.value.id})},
        {label: t('Video yükle'), icon: Upload, href: route('channel-dashboard.video.upload.index', {channel: channel.value.id})},
        {label: t('Ayarlar'), icon: Settings, href: route('settings.index')},
    ] : [])

    const itemClass = 'flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-muted'
</script>

<template>
<DropdownMenuRoot>
    <DropdownMenuTrigger class="rounded-full" :aria-label="$t('Hesap menüsü')">
        <Avatar :src="channel?.channel_photo_url" :name="channel?.name ?? user?.name" size="sm"/>
    </DropdownMenuTrigger>

    <DropdownMenuPortal>
        <DropdownMenuContent align="end" :side-offset="8"
                             class="z-50 w-64 rounded-2xl border border-line bg-surface-raised p-1.5 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <div class="flex items-center gap-3 px-3 py-2.5">
                <Avatar :src="channel?.channel_photo_url" :name="channel?.name ?? user?.name"/>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold">{{ channel?.name ?? user?.name }}</p>
                    <p class="truncate text-xs text-fg-muted">{{ user?.email }}</p>
                </div>
            </div>

            <DropdownMenuSeparator class="my-1 h-px bg-line"/>

            <DropdownMenuItem v-for="item in items" :key="item.label" :class="itemClass"
                              @select="router.visit(item.href)">
                <component :is="item.icon" class="size-4 text-fg-muted"/>
                {{ item.label }}
            </DropdownMenuItem>

            <DropdownMenuSeparator v-if="items.length" class="my-1 h-px bg-line"/>

            <DropdownMenuItem :class="itemClass" @select="logout">
                <LogOut class="size-4 text-fg-muted"/>
                {{ $t('Çıkış yap') }}
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenuPortal>
</DropdownMenuRoot>
</template>
