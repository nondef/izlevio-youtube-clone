<script setup>
    import {ref} from "vue";
    import {router} from "@inertiajs/vue3";
    import {ListVideo, Pencil, Trash2} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import NoContent from "@Components/NoContent.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import PlaylistCover from "@Components/Playlist/PlaylistCover.vue";
    import PlaylistSort from "@Components/Playlist/PlaylistSort.vue";
    import PlaylistVideoRow from "@Components/Playlist/PlaylistVideoRow.vue";
    import PlaylistSkeleton from "@Components/Playlist/PlaylistSkeleton.vue";
    import PlaylistFormDialog from "@Components/Playlist/PlaylistFormDialog.vue";
    import {useToast} from "@Composables/useToast.js";
    import {listVideoHref, usePlaylistItems} from "@Composables/usePlaylistItems.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        playlist: Object,
        items: Object,
        total: Number,
        sort: String,
        // Herkese açık liste başkası tarafından açıldıysa false: düzenleme gizlenir
        canManage: Boolean,
    })

    const toast = useToast()
    const {items, total, loading, sentinel, remove} = usePlaylistItems(props)

    const sorts = [
        {value: 'oldest', label: t('Eklenme sırası')},
        {value: 'newest', label: t('En son eklenenler')},
    ]

    const changeSort = sort => router.get(
        route('playlist.show', {playlist: props.playlist.id}),
        sort === 'oldest' ? {} : {sort},
        {only: ['items', 'sort'], preserveState: true, preserveScroll: true, replace: true},
    )

    const removeItem = item => remove(
        item,
        route('playlist.items.destroy', {playlist: props.playlist.id, video: item.video.id}),
        t('Video ":name" listesinden kaldırıldı', {name: props.playlist.title}),
    )

    // ---- Düzenle / sil ----

    const editing = ref(false)

    const updated = () => {
        router.reload({only: ['playlist'], preserveScroll: true})
        toast.success(t('Liste güncellendi'))
    }

    const confirmDelete = ref(false)
    const deleting = ref(false)

    const destroy = async () => {
        deleting.value = true

        try {
            await axios.delete(route('playlist.destroy', {playlist: props.playlist.id}))
            toast.success(t('":name" listesi silindi', {name: props.playlist.title}))
            router.visit(route('feed.playlists.index'))
        } catch (error) {
            toast.error(error)
            deleting.value = false
        }
    }
</script>

<template>
<AppLayout :head-title="playlist.title" :card="false" class="px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto grid grid-cols-1 max-w-7xl items-start gap-6 lg:grid-cols-[22rem_minmax(0,1fr)] lg:gap-8">
        <PlaylistCover :title="playlist.title"
                       :description="playlist.description"
                       :video="items.data[0]?.video"
                       :play-href="items.data[0] && listVideoHref(items.data[0].video.id, playlist.id, sort, 'oldest')"
                       :total="total"
                       :icon="ListVideo"
                       :is-public="playlist.is_public"
                       :owner="canManage ? null : playlist.owner">
            <template v-if="canManage" #actions>
                <button type="button"
                        class="inline-flex size-10 items-center justify-center rounded-full bg-white/15 backdrop-blur transition-colors hover:bg-white/25"
                        :aria-label="$t('Listeyi düzenle')" :title="$t('Listeyi düzenle')"
                        @click="editing = true">
                    <Pencil class="size-4"/>
                </button>
                <button type="button"
                        class="inline-flex size-10 items-center justify-center rounded-full bg-white/15 backdrop-blur transition-colors hover:bg-white/25"
                        :aria-label="$t('Listeyi sil')" :title="$t('Listeyi sil')"
                        @click="confirmDelete = true">
                    <Trash2 class="size-4"/>
                </button>
            </template>
        </PlaylistCover>

        <section class="min-w-0">
            <NoContent v-if="items.data.length === 0"
                       :icon="ListVideo"
                       :title="$t('Bu listede henüz video yok')"
                       :description="canManage ? $t('Videoları izlerken “Kaydet” butonuyla bu listeye ekleyebilirsiniz.') : null"
                       :link="{text: $t('Videolara göz at'), href: route('home')}"/>

            <template v-else>
                <PlaylistSort :options="sorts" :model-value="sort" @update:model-value="changeSort"/>

                <!-- Kaldırılan video kayarak söner (app.css .row); sıralama değişince liste yeniden sırayla gelir -->
                <TransitionGroup :key="sort" tag="ol" name="row" class="stagger relative space-y-1">
                    <li v-for="(item, index) in items.data" :key="item.id">
                        <PlaylistVideoRow :video="item.video"
                                          :href="listVideoHref(item.video.id, playlist.id, sort, 'oldest')"
                                          :position="index + 1"
                                          :watched="item.watched"
                                          :remove-label="canManage ? $t('Listeden kaldır') : null"
                                          @remove="removeItem(item)"/>
                    </li>
                </TransitionGroup>

                <PlaylistSkeleton v-if="loading"/>
            </template>

            <div ref="sentinel" aria-hidden="true"></div>
        </section>
    </div>

    <PlaylistFormDialog v-if="canManage" v-model:open="editing" :playlist="playlist" @saved="updated"/>

    <ConfirmDialog v-if="canManage" v-model:open="confirmDelete"
                   :loading="deleting"
                   :title="$t('Liste silinsin mi?')"
                   :description="$t('“:name” listesi kalıcı olarak silinir. Listedeki videolar silinmez.', {name: playlist.title})"
                   confirm-label="Listeyi sil"
                   @confirm="destroy"/>
</AppLayout>
</template>
