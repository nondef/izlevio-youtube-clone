<script setup>
    import {ref} from "vue";
    import {router} from "@inertiajs/vue3";
    import {CheckCheck, Clock3} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import NoContent from "@Components/NoContent.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import PlaylistCover from "@Components/Playlist/PlaylistCover.vue";
    import PlaylistSort from "@Components/Playlist/PlaylistSort.vue";
    import PlaylistVideoRow from "@Components/Playlist/PlaylistVideoRow.vue";
    import PlaylistSkeleton from "@Components/Playlist/PlaylistSkeleton.vue";
    import {useToast} from "@Composables/useToast.js";
    import {listVideoHref, usePlaylistItems} from "@Composables/usePlaylistItems.js";
    import {prefersReducedMotion} from "@Utils/viewTransition.js";
    import {t, tc} from "@Utils/i18n.js";

    const props = defineProps({
        items: Object,
        total: Number,
        sort: String,
    })

    const toast = useToast()
    const {items, total, loading, sentinel, remove} = usePlaylistItems(props)

    const sorts = [
        {value: 'newest', label: t('En son eklenenler')},
        {value: 'oldest', label: t('İlk eklenenler')},
    ]

    const changeSort = sort => router.get(
        route('playlist.watchLater.index'),
        sort === 'newest' ? {} : {sort},
        {only: ['items', 'sort'], preserveState: true, preserveScroll: true, replace: true},
    )

    const removeItem = item => remove(
        item,
        route('playlist.watchLater.destroy', {video: item.video.id}),
        t('Video listeden kaldırıldı'),
    )

    const confirmClear = ref(false)
    const clearing = ref(false)

    // İzlenmiş videolar yukarıdan aşağı sırayla sağa kayarak söner, sonra liste yenilenir
    const SWEEP_STEP = 60
    const sweeping = ref(new Map())

    const sweepWatched = () => {
        const watched = items.value.data.filter(item => item.watched)
        if (!watched.length || prefersReducedMotion()) return Promise.resolve()

        sweeping.value = new Map(watched.map((item, index) => [item.id, index * SWEEP_STEP]))

        // Satırlar liste yenilenene kadar sönük kalır (aksi halde bir an geri görünürler)
        return new Promise(resolve => setTimeout(resolve, Math.min(watched.length, 12) * SWEEP_STEP + 350))
    }

    const clearWatched = async () => {
        clearing.value = true

        try {
            const {data} = await axios.delete(route('playlist.watchLater.clearWatched'))
            confirmClear.value = false
            await sweepWatched()
            router.reload({only: ['items', 'total'], preserveScroll: true, onFinish: () => sweeping.value = new Map()})
            toast.success(data.removed > 0 ? tc(':count izlenmiş video kaldırıldı', data.removed) : t('Kaldırılacak izlenmiş video yok'))
        } catch (error) {
            toast.error(error)
        } finally {
            clearing.value = false
        }
    }
</script>

<template>
<AppLayout :head-title="$t('Daha sonra izle')" :card="false" class="px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto grid grid-cols-1 max-w-7xl items-start gap-6 lg:grid-cols-[22rem_minmax(0,1fr)] lg:gap-8">
        <PlaylistCover :title="$t('Daha sonra izle')" :video="items.data[0]?.video"
                       :play-href="items.data[0] && listVideoHref(items.data[0].video.id, 'WL', sort, 'newest')"
                       :total="total" :icon="Clock3">
            <template #actions>
                <button v-if="total > 0" type="button"
                        class="group/clear inline-flex h-10 items-center gap-2 rounded-full bg-white/15 px-4 text-sm font-medium backdrop-blur transition-colors hover:bg-white/25"
                        @click="confirmClear = true">
                    <CheckCheck class="size-4 group-hover/clear:animate-[like-pop_450ms_cubic-bezier(0.3,1.5,0.5,1)]"/>
                    {{ $t('İzlediklerimi kaldır') }}
                </button>
            </template>
        </PlaylistCover>

        <section class="min-w-0">
            <NoContent v-if="items.data.length === 0"
                       :icon="Clock3"
                       :title="$t('Listeniz boş')"
                       :description="$t('Videoların altındaki “Daha sonra izle” butonuyla kaydettikleriniz burada birikir.')"
                       :link="{text: $t('Videolara göz at'), href: route('home')}"/>

            <template v-else>
                <PlaylistSort :options="sorts" :model-value="sort" @update:model-value="changeSort"/>

                <!-- Kaldırılan video kayarak söner (app.css .row); sıralama değişince liste yeniden sırayla gelir -->
                <TransitionGroup :key="sort" tag="ol" name="row" class="stagger relative space-y-1">
                    <li v-for="(item, index) in items.data" :key="item.id"
                        :class="sweeping.has(item.id) && 'animate-sweep-out'"
                        :style="sweeping.has(item.id) ? {animationDelay: `${Math.min(sweeping.get(item.id), 660)}ms`} : null">
                        <PlaylistVideoRow :video="item.video"
                                          :href="listVideoHref(item.video.id, 'WL', sort, 'newest')"
                                          :position="index + 1"
                                          :watched="item.watched"
                                          :remove-label="$t('Daha sonra izle listesinden kaldır')"
                                          @remove="removeItem(item)"/>
                    </li>
                </TransitionGroup>

                <PlaylistSkeleton v-if="loading"/>
            </template>

            <div ref="sentinel" aria-hidden="true"></div>
        </section>
    </div>

    <ConfirmDialog v-model:open="confirmClear"
                   :loading="clearing"
                   :title="$t('İzlenen videolar kaldırılsın mı?')"
                   :description="$t('İzlediğiniz tüm videolar “Daha sonra izle” listesinden kaldırılır.')"
                   :confirm-label="$t('Kaldır')"
                   @confirm="clearWatched"/>
</AppLayout>
</template>
