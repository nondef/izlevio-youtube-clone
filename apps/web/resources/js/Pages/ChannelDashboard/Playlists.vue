<script setup>
    import {computed, ref} from "vue";
    import {Link, router} from "@inertiajs/vue3";
    import {ExternalLink, Globe, ListVideo, Lock, Pencil, Plus, Trash2} from "@lucide/vue";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import Button from "@Components/ui/Button.vue";
    import Switch from "@Components/ui/Switch.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import PlaylistFormDialog from "@Components/Playlist/PlaylistFormDialog.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        channel: Object,
        // PlaylistCards::card + description
        playlists: Array,
    })

    const toast = useToast()
    const publicCount = computed(() => props.playlists.filter(playlist => playlist.is_public).length)

    const reload = () => router.reload({only: ['playlists'], preserveScroll: true})

    // ---- Görünürlük: herkese açık listeler kanal sayfasında görünür ----
    const setVisibility = async (playlist, isPublic) => {
        const previous = playlist.is_public
        playlist.is_public = isPublic

        try {
            await axios.patch(route('playlist.update', {playlist: playlist.id}), {
                title: playlist.title,
                description: playlist.description,
                is_public: isPublic,
            })
            toast.success(isPublic ? t('":name" kanalınızda görünüyor', {name: playlist.title}) : t('":name" gizlendi', {name: playlist.title}))
        } catch (error) {
            playlist.is_public = previous
            toast.error(error)
        }
    }

    // ---- Oluştur / düzenle ----
    const formOpen = ref(false)
    const editing = ref(null)

    const openForm = (playlist = null) => {
        editing.value = playlist
        formOpen.value = true
    }

    const saved = playlist => {
        reload()
        toast.success(editing.value ? t('Liste güncellendi') : t('":name" listesi oluşturuldu', {name: playlist.title}))
    }

    // ---- Sil ----
    const pendingDelete = ref(null)
    const confirmOpen = ref(false)
    const deleting = ref(false)

    const askDelete = playlist => {
        pendingDelete.value = playlist
        confirmOpen.value = true
    }

    const destroy = async () => {
        deleting.value = true

        try {
            await axios.delete(route('playlist.destroy', {playlist: pendingDelete.value.id}))
            confirmOpen.value = false
            toast.success(t('":name" listesi silindi', {name: pendingDelete.value.title}))
            reload()
        } catch (error) {
            toast.error(error)
        } finally {
            deleting.value = false
        }
    }
</script>

<template>
<ChannelDashboard :head-title="$t('Oynatma listeleri')" :title="$t('Oynatma listeleri')"
                  :description="$t('Herkese açık listeler kanal sayfanızın “Oynatma listeleri” sekmesinde görünür.')">
    <template #actions>
        <Button variant="outline" :href="route('channel.playlists', {identifier: channel.identifier})">
            <ExternalLink class="size-4"/> {{ $t('Kanalda gör') }}
        </Button>
        <Button @click="openForm()">
            <Plus class="size-4"/> {{ $t('Yeni liste') }}
        </Button>
    </template>

    <div v-if="playlists.length === 0" class="flex flex-col items-center rounded-2xl border border-line bg-surface shadow-card px-6 py-20 text-center">
        <span class="flex size-14 items-center justify-center rounded-2xl bg-muted text-fg-muted"><ListVideo class="size-7"/></span>
        <p class="mt-4 font-semibold">{{ $t('Henüz oynatma listeniz yok') }}</p>
        <p class="mt-1 max-w-sm text-sm text-fg-muted">{{ $t('Videolarınızı konularına göre gruplayın; herkese açık listeler izleyicilerin kanalınızı keşfetmesine yardım eder.') }}</p>
        <Button class="mt-6" @click="openForm()"><Plus class="size-4"/> {{ $t('Yeni liste') }}</Button>
    </div>

    <section v-else class="overflow-hidden rounded-2xl border border-line bg-surface shadow-card" :aria-label="$t('Oynatma listeleri')">
        <p class="border-b border-line px-5 py-3 text-sm text-fg-muted sm:px-6">
            {{ $tc(':count liste', playlists.length) }} · {{ $t(':count herkese açık', {count: publicCount}) }}
        </p>

        <ul class="stagger divide-y divide-line">
            <li v-for="playlist in playlists" :key="playlist.id" class="group flex flex-wrap items-center gap-4 px-5 py-3 sm:flex-nowrap sm:px-6">
                <Link :href="playlist.href" class="relative w-28 shrink-0 overflow-hidden rounded-lg bg-muted">
                    <img v-if="playlist.thumbnail" :src="playlist.thumbnail" alt="" class="aspect-video w-full object-cover">
                    <span v-else class="flex aspect-video items-center justify-center text-fg-subtle"><ListVideo class="size-6"/></span>
                    <span class="absolute right-1 bottom-1 rounded bg-black/80 px-1 text-[10px] font-semibold text-white tabular-nums">{{ $tc(':count video', playlist.videos_count) }}</span>
                </Link>

                <div class="min-w-0 flex-1">
                    <Link :href="playlist.href" class="block truncate text-sm font-medium hover:underline">{{ playlist.title }}</Link>
                    <p class="truncate text-xs text-fg-muted">{{ playlist.description || $t('Açıklama yok') }}</p>
                    <p class="mt-0.5 text-xs text-fg-subtle">{{ $t(':date güncellendi', {date: playlist.updated_at}) }}</p>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <component :is="playlist.is_public ? Globe : Lock" class="size-4 text-fg-subtle"/>
                    <span class="w-24 text-fg-muted">{{ playlist.is_public ? $t('Herkese açık') : $t('Gizli') }}</span>
                    <Switch :model-value="playlist.is_public" :aria-label="$t(':name: herkese açık', {name: playlist.title})"
                            @update:model-value="value => setVisibility(playlist, value)"/>
                </label>

                <div class="flex gap-0.5 opacity-100 transition-opacity lg:opacity-0 lg:group-focus-within:opacity-100 lg:group-hover:opacity-100">
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Düzenle')" :title="$t('Düzenle')" @click="openForm(playlist)">
                        <Pencil class="size-4"/>
                    </Button>
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Sil')" :title="$t('Sil')" @click="askDelete(playlist)">
                        <Trash2 class="size-4"/>
                    </Button>
                </div>
            </li>
        </ul>
    </section>

    <PlaylistFormDialog v-model:open="formOpen" :playlist="editing" @saved="saved"/>

    <ConfirmDialog v-model:open="confirmOpen" :loading="deleting"
                   :title="$t('Liste silinsin mi?')"
                   :description="pendingDelete ? $t('“:name” listesi kalıcı olarak silinir. Listedeki videolar silinmez.', {name: pendingDelete.title}) : ''"
                   confirm-label="Listeyi sil"
                   @confirm="destroy"/>
</ChannelDashboard>
</template>
