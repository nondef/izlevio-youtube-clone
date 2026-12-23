<script setup>
    import {computed, nextTick, ref, watch} from "vue";
    import {
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
    } from "reka-ui";
    import {Clock3, Globe, Lock, Plus, X} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const open = defineModel('open', {type: Boolean, default: false})

    const props = defineProps({
        videoId: {
            type: String,
            required: true,
        },
    })

    // Video en az bir listedeyse true; "Kaydet" butonunun durumu buna göre değişir
    const savedModel = defineModel('saved', {type: Boolean, default: false})

    const toast = useToast()

    const loading = ref(false)
    const watchLater = ref(false)
    const playlists = ref([])

    const load = async () => {
        loading.value = true

        try {
            const {data} = await axios.get(route('playlist.forVideo', {video: props.videoId}))
            watchLater.value = data.watch_later
            playlists.value = data.playlists
        } catch (error) {
            toast.error(error)
            open.value = false
        } finally {
            loading.value = false
        }
    }

    // Her açılışta güncel durum alınır; başka sekmede değişmiş olabilir
    watch(open, value => {
        if (value) {
            load()
        } else {
            creating.value = false
        }
    })

    const saved = computed(() => watchLater.value || playlists.value.some(playlist => playlist.contains))
    watch(saved, value => !loading.value && (savedModel.value = value))

    // ---- Ekle / çıkar: hemen değişir, istek başarısız olursa geri alınır ----

    const toggle = async (target, url, label) => {
        const adding = !target.value
        target.value = adding

        try {
            await (adding ? axios.put(url) : axios.delete(url))
            toast.success(adding ? t('":name" listesine kaydedildi', {name: label}) : t('":name" listesinden kaldırıldı', {name: label}))
        } catch (error) {
            target.value = !adding
            toast.error(error)
        }
    }

    const toggleWatchLater = () => toggle(
        watchLater,
        route(watchLater.value ? 'playlist.watchLater.destroy' : 'playlist.watchLater.store', {video: props.videoId}),
        t('Daha sonra izle'),
    )

    const togglePlaylist = playlist => toggle(
        {
            get value() { return playlist.contains },
            set value(contains) { playlist.contains = contains },
        },
        route(playlist.contains ? 'playlist.items.destroy' : 'playlist.items.store', {playlist: playlist.id, video: props.videoId}),
        playlist.title,
    )

    // ---- Yeni liste ----

    const creating = ref(false)
    const createForm = ref(null)
    const title = ref('')
    const titleError = ref('')
    const submitting = ref(false)

    const startCreating = async () => {
        creating.value = true
        title.value = ''
        titleError.value = ''
        await nextTick()
        createForm.value?.querySelector('input')?.focus()
    }

    const create = async () => {
        submitting.value = true
        titleError.value = ''

        try {
            const {data} = await axios.post(route('playlist.store'), {title: title.value, video_id: props.videoId})
            playlists.value.unshift({...data, contains: true})
            creating.value = false
            toast.success(t('":name" listesi oluşturuldu', {name: data.title}))
        } catch (error) {
            error.response?.status === 422
                ? titleError.value = error.response.data.errors.title?.[0] ?? ''
                : toast.error(error)
        } finally {
            submitting.value = false
        }
    }
</script>

<template>
<DialogRoot v-model:open="open">
    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-1/2 left-1/2 z-50 flex max-h-[min(36rem,calc(100dvh-2rem))] w-[calc(100%-2rem)] max-w-sm -translate-x-1/2 -translate-y-1/2 flex-col rounded-2xl border border-line bg-surface-raised shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
                <DialogTitle class="text-lg font-semibold">{{ $t('Videoyu kaydet') }}</DialogTitle>
                <DialogClose as-child>
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Kapat')">
                        <X class="size-4"/>
                    </Button>
                </DialogClose>
            </div>
            <DialogDescription class="sr-only">{{ $t('Videonun kaydedileceği listeleri seçin') }}</DialogDescription>

            <div class="min-h-0 flex-1 overflow-y-auto px-2">
                <div v-if="loading" class="space-y-1 px-3 py-1" role="status">
                    <div v-for="n in 3" :key="n" class="flex h-10 skeleton items-center gap-3">
                        <div class="size-5 rounded bg-muted"></div>
                        <div class="h-3.5 w-1/2 rounded-full bg-muted"></div>
                    </div>
                    <span class="sr-only">{{ $t('Yükleniyor...') }}</span>
                </div>

                <ul v-else>
                    <li>
                        <label class="flex h-11 cursor-pointer items-center gap-3 rounded-xl px-3 text-sm hover:bg-muted">
                            <input type="checkbox" :checked="watchLater" class="size-5 rounded accent-accent"
                                   @change="toggleWatchLater">
                            <span class="min-w-0 flex-1 truncate">{{ $t('Daha sonra izle') }}</span>
                            <Clock3 class="size-4 shrink-0 text-fg-subtle"/>
                        </label>
                    </li>
                    <li v-for="playlist in playlists" :key="playlist.id">
                        <label class="flex h-11 cursor-pointer items-center gap-3 rounded-xl px-3 text-sm hover:bg-muted">
                            <input type="checkbox" :checked="playlist.contains" class="size-5 rounded accent-accent"
                                   @change="togglePlaylist(playlist)">
                            <span class="min-w-0 flex-1 truncate">{{ playlist.title }}</span>
                            <Globe v-if="playlist.is_public" class="size-4 shrink-0 text-fg-subtle" :aria-label="$t('Herkese açık')"/>
                            <Lock v-else class="size-4 shrink-0 text-fg-subtle" :aria-label="$t('Gizli')"/>
                        </label>
                    </li>
                </ul>
            </div>

            <div class="border-t border-line p-3">
                <form v-if="creating" ref="createForm" class="space-y-3 p-2" @submit.prevent="create">
                    <Field v-model="title" :label="$t('Ad')" :maxlength="150" :error="titleError"
                           :placeholder="$t('Liste için bir ad girin')" required/>
                    <p class="flex items-center gap-1.5 text-xs text-fg-muted">
                        <Lock class="size-3.5"/>
                        {{ $t('Yeni liste gizli oluşturulur; liste sayfasından herkese açık yapabilirsiniz.') }}
                    </p>
                    <div class="flex justify-end gap-2">
                        <Button variant="ghost" @click="creating = false">{{ $t('Vazgeç') }}</Button>
                        <Button type="submit" :loading="submitting" :disabled="!title.trim()">{{ $t('Oluştur') }}</Button>
                    </div>
                </form>
                <Button v-else variant="ghost" class="w-full justify-start" :disabled="loading" @click="startCreating">
                    <Plus class="size-5"/>
                    {{ $t('Yeni oynatma listesi') }}
                </Button>
            </div>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
