<script setup>
    import {router} from "@inertiajs/vue3";
    import {ThumbsUp} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import NoContent from "@Components/NoContent.vue";
    import PlaylistCover from "@Components/Playlist/PlaylistCover.vue";
    import PlaylistSort from "@Components/Playlist/PlaylistSort.vue";
    import PlaylistVideoRow from "@Components/Playlist/PlaylistVideoRow.vue";
    import PlaylistSkeleton from "@Components/Playlist/PlaylistSkeleton.vue";
    import {listVideoHref, usePlaylistItems} from "@Composables/usePlaylistItems.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        items: Object,
        total: Number,
        sort: String,
    })

    const {items, total, loading, sentinel, remove} = usePlaylistItems(props)

    const sorts = [
        {value: 'newest', label: t('Son beğenilenler')},
        {value: 'oldest', label: t('İlk beğenilenler')},
    ]

    const changeSort = sort => router.get(
        route('playlist.videos.like.index'),
        sort === 'newest' ? {} : {sort},
        {only: ['items', 'sort'], preserveState: true, preserveScroll: true, replace: true},
    )

    const removeItem = item => remove(
        item,
        route('playlist.videos.like.destroy', {video: item.video.id}),
        t('Beğeni geri alındı'),
    )
</script>

<template>
<AppLayout :head-title="$t('Beğendiğim videolar')" :card="false" class="px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto grid grid-cols-1 max-w-7xl items-start gap-6 lg:grid-cols-[22rem_minmax(0,1fr)] lg:gap-8">
        <PlaylistCover :title="$t('Beğendiğim videolar')" :video="items.data[0]?.video"
                       :play-href="items.data[0] && listVideoHref(items.data[0].video.id, 'LL', sort, 'newest')"
                       :total="total" :icon="ThumbsUp"/>

        <section class="min-w-0">
            <NoContent v-if="items.data.length === 0"
                       :icon="ThumbsUp"
                       :title="$t('Henüz beğendiğiniz video yok')"
                       :description="$t('Beğendiğiniz videolar burada toplanır, böylece onlara kolayca geri dönebilirsiniz.')"
                       :link="{text: $t('Videolara göz at'), href: route('home')}"/>

            <template v-else>
                <PlaylistSort :options="sorts" :model-value="sort" @update:model-value="changeSort"/>

                <!-- Kaldırılan video kayarak söner (app.css .row); sıralama değişince liste yeniden sırayla gelir -->
                <TransitionGroup :key="sort" tag="ol" name="row" class="stagger relative space-y-1">
                    <li v-for="(item, index) in items.data" :key="item.id">
                        <PlaylistVideoRow :video="item.video"
                                          :href="listVideoHref(item.video.id, 'LL', sort, 'newest')"
                                          :position="index + 1"
                                          :watched="item.watched"
                                          :remove-label="$t('Beğenmekten vazgeç')"
                                          @remove="removeItem(item)"/>
                    </li>
                </TransitionGroup>

                <PlaylistSkeleton v-if="loading"/>
            </template>

            <div ref="sentinel" aria-hidden="true"></div>
        </section>
    </div>
</AppLayout>
</template>
