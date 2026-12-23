<script setup>
    import {computed} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {Clock3, Download, History, LayoutDashboard, ListVideo, Settings, ThumbsUp} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import VideoLists from "@Components/VideoLists.vue";
    import PlaylistCard from "@Components/Playlist/PlaylistCard.vue";
    import Shelf from "@Components/Shelf.vue";
    import {formatDuration, formatBytes} from "@Utils/format.js";
    import {offlineSupported} from "@Services/offlineDownloads.js";
    import {useOfflineDownloads} from "@Composables/useOfflineDownloads.js";

    defineProps({
        history: Array,
        playlists: Array,
        playlistsCount: Number,
        watchLater: Object,
        liked: Object,
    })

    const page = usePage()
    const user = computed(() => page.props.auth.user)
    const channel = computed(() => page.props.auth.channel)

    const playlistIcons = {'watch-later': Clock3, liked: ThumbsUp}

    // İndirilenler tarayıcıda tutulur (bkz. useOfflineDownloads.js)
    const {list: downloads} = useOfflineDownloads()
</script>

<template>
<AppLayout :head-title="$t('Siz')" :card="false" class="px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-[1720px] space-y-8">
        <!-- Profil -->
        <header class="flex flex-col gap-5 sm:flex-row sm:items-center sm:gap-6">
            <!-- Avatar büyüyerek gelir; etrafında yavaşça dönen vurgu halkası -->
            <span class="profile-ring animate-[pop-in_450ms_cubic-bezier(0.3,1.4,0.5,1)_both] w-fit">
                <Avatar :src="channel?.channel_photo_url" :name="channel?.name ?? user.name" size="xl" class="ring-4 ring-canvas"/>
            </span>

            <div class="min-w-0 flex-1 animate-[rise_380ms_cubic-bezier(0.2,0.7,0.3,1)_150ms_both]">
                <h1 class="truncate text-2xl font-bold tracking-tight sm:text-4xl">{{ channel?.name ?? user.name }}</h1>
                <p class="mt-1 truncate text-sm text-fg-muted">
                    <template v-if="channel">
                        @{{ channel.identifier }}
                        <span aria-hidden="true">·</span>
                        <Link :href="route('channel.home', {identifier: channel.identifier})" class="font-medium text-fg hover:underline">
                            {{ $t('Kanalı görüntüle') }}
                        </Link>
                    </template>
                    <template v-else>{{ user.email }}</template>
                </p>

                <div class="mt-4 flex flex-wrap gap-2 animate-[rise_380ms_cubic-bezier(0.2,0.7,0.3,1)_250ms_both]">
                    <Button v-if="channel" variant="secondary" size="sm"
                            :href="route('channel-dashboard.index', {channel: channel.id})">
                        <LayoutDashboard class="size-4"/>
                        {{ $t('Kanal paneli') }}
                    </Button>
                    <Button variant="secondary" size="sm" :href="route('settings.index')">
                        <Settings class="size-4"/>
                        {{ $t('Ayarlar') }}
                    </Button>
                </div>
            </div>
        </header>

        <Shelf :title="$t('Geçmiş')" :icon="History" :href="route('feed.history.index')"
               :empty="history.length === 0" :empty-text="$t('İzlediğiniz videolar burada görünür.')">
            <div v-for="video in history" :key="video.id" class="w-64 shrink-0 snap-start sm:w-72">
                <VideoLists :video="video" show-channel-name/>
            </div>
        </Shelf>

        <Shelf :title="$t('Oynatma listeleri')" :icon="ListVideo" :href="route('feed.playlists.index')" :count="playlistsCount || undefined">
            <div v-for="playlist in playlists" :key="playlist.id" class="w-64 shrink-0 snap-start sm:w-72">
                <PlaylistCard :playlist="playlist" :icon="playlistIcons[playlist.id]"/>
            </div>
        </Shelf>

        <Shelf :title="$t('Daha sonra izle')" :icon="Clock3" :href="route('playlist.watchLater.index')" :count="watchLater.total || undefined"
               :empty="watchLater.videos.length === 0" :empty-text="$t('Videolardaki “Kaydet” butonuyla daha sonra izlemek için ekleyin.')">
            <div v-for="video in watchLater.videos" :key="video.id" class="w-64 shrink-0 snap-start sm:w-72">
                <VideoLists :video="video" show-channel-name/>
            </div>
        </Shelf>

        <Shelf :title="$t('Beğendiğim videolar')" :icon="ThumbsUp" :href="route('playlist.videos.like.index')" :count="liked.total || undefined"
               :empty="liked.videos.length === 0" :empty-text="$t('Beğendiğiniz videolar burada görünür.')">
            <div v-for="video in liked.videos" :key="video.id" class="w-64 shrink-0 snap-start sm:w-72">
                <VideoLists :video="video" show-channel-name/>
            </div>
        </Shelf>

        <Shelf v-if="offlineSupported" :title="$t('İndirilenler')" :icon="Download" :href="route('feed.downloads.index')"
               :count="downloads.length || undefined"
               :empty="downloads.length === 0" :empty-text="$t('İndirdiğiniz videoları internet olmadan izleyebilirsiniz.')">
            <Link v-for="item in downloads" :key="item.id" :href="route('feed.downloads.index')"
                  class="group w-64 shrink-0 snap-start sm:w-72">
                <div class="relative overflow-hidden rounded-xl bg-muted">
                    <img :src="item.thumbnail" alt="" loading="lazy"
                         class="aspect-video w-full object-cover transition duration-300 group-hover:scale-[1.03]">
                    <span v-if="item.duration"
                          class="absolute right-2 bottom-2 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
                        {{ formatDuration(item.duration) }}
                    </span>
                </div>
                <h3 class="mt-3 line-clamp-2 leading-snug font-semibold group-hover:text-fg-muted">{{ item.title }}</h3>
                <p class="mt-1 text-sm text-fg-muted">{{ item.quality }}p · {{ formatBytes(item.size) }}</p>
            </Link>
        </Shelf>
    </div>
</AppLayout>
</template>
