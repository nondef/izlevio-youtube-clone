<script setup>
    import {ref} from "vue";
    import {router} from "@inertiajs/vue3";
    import {Clock3, ListVideo, Plus, ThumbsUp} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import PlaylistCard from "@Components/Playlist/PlaylistCard.vue";
    import PlaylistFormDialog from "@Components/Playlist/PlaylistFormDialog.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    defineProps({
        builtIn: Array,
        playlists: Array,
    })

    const toast = useToast()
    const builtInIcons = {'watch-later': Clock3, liked: ThumbsUp}

    const creating = ref(false)

    const created = playlist => {
        router.reload({only: ['playlists'], preserveScroll: true})
        toast.success(t('":name" listesi oluşturuldu', {name: playlist.title}))
    }
</script>

<template>
<AppLayout :head-title="$t('Oynatma listeleri')" :card="false" class="px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-7xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $t('Oynatma listeleri') }}</h1>
            <Button @click="creating = true">
                <Plus class="size-4"/>
                {{ $t('Yeni oynatma listesi') }}
            </Button>
        </div>

        <div class="stagger mt-6 grid grid-cols-[repeat(auto-fill,minmax(min(100%,15rem),1fr))] gap-x-4 gap-y-8">
            <PlaylistCard v-for="playlist in builtIn" :key="playlist.id"
                          :playlist="playlist"
                          :icon="builtInIcons[playlist.id]"/>

            <PlaylistCard v-for="playlist in playlists" :key="playlist.id" :playlist="playlist"/>

            <!-- Yeni liste kartı: henüz liste yokken de nereden başlanacağını gösterir -->
            <button type="button"
                    class="group flex aspect-video flex-col items-center justify-center gap-2 self-start rounded-xl border-2 border-dashed border-line text-sm font-medium text-fg-muted transition-colors hover:border-fg-subtle hover:text-fg mt-2"
                    @click="creating = true">
                <span class="flex size-10 items-center justify-center rounded-full bg-muted transition-colors group-hover:bg-accent group-hover:text-accent-fg">
                    <Plus class="size-5 transition-transform duration-300 group-hover:rotate-90"/>
                </span>
                {{ $t('Yeni oynatma listesi') }}
            </button>
        </div>

        <p v-if="playlists.length === 0" class="mt-10 flex items-center gap-2 text-sm text-fg-muted">
            <ListVideo class="size-4 shrink-0"/>
            {{ $t('Videoları izlerken “Kaydet” butonuyla kendi listelerinize ekleyebilirsiniz.') }}
        </p>
    </div>

    <PlaylistFormDialog v-model:open="creating" @saved="created"/>
</AppLayout>
</template>
