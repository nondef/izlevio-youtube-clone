<script setup>
    import {computed} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {ArrowLeft, Clapperboard, ExternalLink, LayoutDashboard, ListVideo, MessageSquare, Palette, Plus, Users} from "@lucide/vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import Logo from "@Components/Logo.vue";
    import {t} from "@Utils/i18n.js";

    const page = usePage()
    const channel = computed(() => page.props.auth.channel)

    const nav = computed(() => {
        const id = channel.value.id

        return [
            {label: t('Genel bakış'), icon: LayoutDashboard, href: route('channel-dashboard.index', {channel: id}), active: route().current('channel-dashboard.index')},
            {label: t('İçerik'), icon: Clapperboard, href: route('channel-dashboard.videos.index', {channel: id}), active: route().current('channel-dashboard.videos.*')},
            {label: t('Oynatma listeleri'), icon: ListVideo, href: route('channel-dashboard.playlists.index', {channel: id}), active: route().current('channel-dashboard.playlists.*')},
            {label: t('Yorumlar'), icon: MessageSquare, href: route('channel-dashboard.comments.index', {channel: id}), active: route().current('channel-dashboard.comments.*')},
            {label: t('Aboneler'), icon: Users, href: route('channel-dashboard.subscriptions.index', {channel: id}), active: route().current('channel-dashboard.subscriptions.*')},
            {label: t('Özelleştirme'), icon: Palette, href: route('channel-dashboard.settings.index', {channel: id}), active: route().current('channel-dashboard.settings.*')},
        ]
    })
</script>

<template>
<div class="flex h-full flex-col bg-rail text-rail-fg">
    <div class="flex h-16 shrink-0 items-center gap-2.5 px-5">
        <Logo custom-class="size-7"/>
        <span class="text-[15px] font-semibold tracking-tight">{{ $t('Stüdyo') }}</span>
    </div>

    <!-- Kanal kartı -->
    <div class="mx-3 rounded-2xl bg-rail-hover p-4">
        <div class="flex items-center gap-3">
            <Avatar :src="channel.channel_photo_url" :name="channel.name" size="lg"/>
            <div class="min-w-0">
                <p class="text-[11px] font-medium tracking-wider text-rail-muted uppercase">{{ $t('Kanalınız') }}</p>
                <p class="truncate font-semibold">{{ channel.name }}</p>
            </div>
        </div>
        <Link :href="route('channel.home', {identifier: channel.identifier})"
              class="mt-3 inline-flex items-center gap-1.5 text-xs font-medium text-rail-muted hover:text-rail-fg">
            {{ $t('Kanalı görüntüle') }} <ExternalLink class="size-3.5"/>
        </Link>
    </div>

    <div class="px-3 pt-4">
        <Link :href="route('channel-dashboard.video.upload.index', {channel: channel.id})"
              class="flex h-11 items-center justify-center gap-2 rounded-xl bg-accent text-sm font-semibold text-accent-fg shadow-lg shadow-accent/20 transition hover:bg-accent-hover">
            <Plus class="size-4"/> {{ $t('Video yükle') }}
        </Link>
    </div>

    <nav :aria-label="$t('Stüdyo menüsü')" class="mt-4 flex-1 space-y-0.5 overflow-y-auto px-3">
        <Link v-for="item in nav" :key="item.label" :href="item.href"
              :aria-current="item.active ? 'page' : undefined"
              :class="item.active ? 'bg-rail-hover text-rail-fg' : 'text-rail-muted hover:bg-rail-hover/60 hover:text-rail-fg'"
              class="relative flex h-10 items-center gap-3 rounded-lg px-3 text-sm font-medium transition-colors">
            <span v-if="item.active" class="absolute top-2 bottom-2 -left-3 w-1 rounded-r-full bg-accent" aria-hidden="true"></span>
            <component :is="item.icon" class="size-[18px]"/>
            {{ item.label }}
        </Link>
    </nav>

    <div class="border-t border-rail-line p-3">
        <Link :href="route('home')"
              class="flex h-10 items-center gap-3 rounded-lg px-3 text-sm font-medium text-rail-muted transition-colors hover:bg-rail-hover/60 hover:text-rail-fg">
            <ArrowLeft class="size-[18px]"/> {{ $t('Siteye dön') }}
        </Link>
    </div>
</div>
</template>
