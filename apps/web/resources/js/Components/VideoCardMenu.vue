<script setup>
    import {ref} from "vue";
    import {useClipboard} from "@vueuse/core";
    import {
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuPortal,
        DropdownMenuRoot,
        DropdownMenuSeparator,
        DropdownMenuTrigger,
    } from "reka-ui";
    import {Clock3, Download, EllipsisVertical, Link2, ListPlus} from "@lucide/vue";
    import SaveToPlaylistDialog from "@Components/Playlist/SaveToPlaylistDialog.vue";
    import DownloadDialog from "@Components/Downloads/DownloadDialog.vue";
    import {useAuthPrompt} from "@Composables/useAuthPrompt.js";
    import {useToast} from "@Composables/useToast.js";
    import {canDownload} from "@Services/offlineDownloads.js";
    import {t} from "@Utils/i18n.js";

    // Video kartındaki ⋮ menüsü
    const props = defineProps({
        video: {
            type: Object,
            required: true,
        },
    })

    const toast = useToast()
    const {requireAuth} = useAuthPrompt()
    const {copy} = useClipboard({legacy: true})

    const saveDialogOpen = ref(false)
    const downloadDialog = ref(null)

    const watchLater = async () => {
        if (!requireAuth()) return

        try {
            await axios.put(route('playlist.watchLater.store', {video: props.video.id}))
            toast.success(t('"Daha sonra izle" listesine kaydedildi'))
        } catch (error) {
            toast.error(error)
        }
    }

    const saveToPlaylist = () => requireAuth() && (saveDialogOpen.value = true)

    const copyLink = async () => {
        await copy(route('view', {v: props.video.id}))
        toast.success(t('Bağlantı kopyalandı'))
    }

    const itemClass = 'flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-muted'
</script>

<template>
<div class="shrink-0">
<DropdownMenuRoot :modal="false">
    <DropdownMenuTrigger
        class="flex size-8 shrink-0 items-center justify-center rounded-full text-fg-muted transition hover:bg-muted hover:text-fg focus-visible:opacity-100 data-[state=open]:bg-muted data-[state=open]:opacity-100 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover:opacity-100"
        :aria-label="$t(':title: işlemler', {title: video.title})">
        <EllipsisVertical class="size-5"/>
    </DropdownMenuTrigger>

    <DropdownMenuPortal>
        <DropdownMenuContent align="end" :side-offset="4"
                             class="z-50 w-60 rounded-2xl border border-line bg-surface-raised p-1.5 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <DropdownMenuItem :class="itemClass" @select="watchLater">
                <Clock3 class="size-4 text-fg-muted"/>
                {{ $t('Daha sonra izle\'ye kaydet') }}
            </DropdownMenuItem>
            <DropdownMenuItem :class="itemClass" @select="saveToPlaylist">
                <ListPlus class="size-4 text-fg-muted"/>
                {{ $t('Oynatma listesine kaydet') }}
            </DropdownMenuItem>
            <DropdownMenuItem v-if="canDownload(video)" :class="itemClass" @select="downloadDialog.request()">
                <Download class="size-4 text-fg-muted"/>
                {{ $t('İndir') }}
            </DropdownMenuItem>
            <DropdownMenuSeparator class="my-1 h-px bg-line"/>
            <DropdownMenuItem :class="itemClass" @select="copyLink">
                <Link2 class="size-4 text-fg-muted"/>
                {{ $t('Bağlantıyı kopyala') }}
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenuPortal>
</DropdownMenuRoot>

<SaveToPlaylistDialog v-model:open="saveDialogOpen" :video-id="video.id"/>
<DownloadDialog v-if="canDownload(video)" ref="downloadDialog" :video="video"/>
</div>
</template>
