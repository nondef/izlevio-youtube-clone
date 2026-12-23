<script setup>
    import {ListVideo} from "@lucide/vue";
    import ChannelLayout from "./Partials/ChannelLayout.vue";
    import PlaylistCard from "@Components/Playlist/PlaylistCard.vue";
    import Button from "@Components/ui/Button.vue";

    defineProps({
        channel: Object,
        // Yalnızca herkese açık listeler
        playlists: Array,
    })
</script>

<template>
<ChannelLayout :channel="channel" :head-title="`${channel.name} · Oynatma listeleri`">
    <template #default="{owner}">
        <div v-if="playlists.length === 0" class="flex flex-col items-center py-20 text-center text-fg-muted">
            <ListVideo class="size-8"/>
            <p class="mt-3">{{ owner ? $t('Henüz herkese açık bir listeniz yok.') : $t('Bu kanalın herkese açık oynatma listesi yok.') }}</p>
            <p v-if="owner" class="mt-1 max-w-sm text-sm">{{ $t('Bir listeyi düzenlerken görünürlüğünü “Herkese açık” yaparsanız burada görünür.') }}</p>
            <Button v-if="owner" variant="secondary" class="mt-6" :href="route('feed.playlists.index')">{{ $t('Listelerim') }}</Button>
        </div>

        <div v-else class="stagger grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-x-4 gap-y-10">
            <PlaylistCard v-for="playlist in playlists" :key="playlist.id" :playlist="playlist"/>
        </div>
    </template>
</ChannelLayout>
</template>
