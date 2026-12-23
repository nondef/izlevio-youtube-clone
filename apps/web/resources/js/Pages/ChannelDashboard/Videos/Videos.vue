<script setup>
    import {computed, reactive, ref, watch} from "vue";
    import {Link, router} from "@inertiajs/vue3";
    import {watchDebounced} from "@vueuse/core";
    import {BarChart3, ExternalLink, Eye, MessageSquare, Pencil, RefreshCw, Search, ThumbsUp, Trash2, Upload, X} from "@lucide/vue";
    import {SwitchRoot, SwitchThumb} from "reka-ui";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import VisibilityBadge from "@Components/Studio/VisibilityBadge.vue";
    import VideoThumbnail from "@Components/Studio/VideoThumbnail.vue";
    import Button from "@Components/ui/Button.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import {formatCompactNumber, formatDuration} from "@Utils/format.js";
    import {useToast} from "@Composables/useToast.js";
    import {useTranscodeStatus} from "@Composables/useTranscodeStatus.js";
    import {useLiveVideoList} from "@Composables/useLiveVideoList.js";
    import {intlLocale, t, tc} from "@Utils/i18n.js";

    const props = defineProps({
        channel: Object,
        videos: Object,
        filters: Object,
    })

    const toast = useToast()

    // ---- Filtreler (URL'de tutulur) ----
    const form = reactive({...props.filters})

    const applyFilters = () => router.get(
        route('channel-dashboard.videos.index', {channel: props.channel.id}),
        Object.fromEntries(Object.entries(form).filter(([, value]) => value)),
        {preserveState: true, preserveScroll: true, replace: true, only: ['videos', 'filters']},
    )

    watchDebounced(() => form.search, applyFilters, {debounce: 300})
    watch(() => [form.visibility, form.sort], applyFilters)

    const hasFilters = computed(() => form.search || form.visibility)
    const clearFilters = () => Object.assign(form, {search: '', visibility: ''})

    const visibilityOptions = [
        {value: '', label: t('Tümü')},
        {value: 'public', label: t('Herkese açık')},
        {value: 'private', label: t('Gizli')},
    ]

    // Yeni yüklenen video listeye hemen eklenir; işlemesi bitince güncel haliyle görünür
    useLiveVideoList(['videos'], {events: ['uploaded', 'ready', 'deleted']})

    // ---- Seçim (yalnızca görünen sayfa) ----
    // Liste yenilenince hâlâ görünen videoların seçimi korunur
    const selected = ref([])
    watch(() => props.videos.data, videos => selected.value = selected.value.filter(id => videos.some(video => video.id === id)))

    const allSelected = computed(() => props.videos.data.length > 0 && selected.value.length === props.videos.data.length)
    const toggleAll = () => selected.value = allSelected.value ? [] : props.videos.data.map(video => video.id)

    // ---- Görünürlük ----
    const visibility = reactive(Object.fromEntries(props.videos.data.map(video => [video.id, video.is_published])))
    watch(() => props.videos.data, videos => videos.forEach(video => visibility[video.id] = video.is_published))

    // ---- Dönüştürme durumu (işlenen videolar canlı güncellenir) ----
    const {statusOf: transcodeOf, retry, retrying} = useTranscodeStatus(() => props.videos.data)
    const statusOf = video => ({...transcodeOf(video), is_published: visibility[video.id]})
    // En az bir kalitesi hazırsa yayınlanabilir; diğer kaliteler işlenmeye devam eder
    const isPlayable = video => Boolean(statusOf(video).playable_at)

    const setVisibility = async (video, value) => {
        const previous = visibility[video.id]
        visibility[video.id] = value

        try {
            await axios.patch(route('channel-dashboard.video.published', {video: video.id}), {is_published: value})
            toast.success(value ? t('Video herkese açık yapıldı') : t('Video gizlendi'))
        } catch (error) {
            visibility[video.id] = previous
            toast.error(error)
        }
    }

    // ---- Silme ----
    const pendingDelete = ref([])
    const confirmOpen = ref(false)
    const deleting = ref(false)

    const askDelete = ids => {
        pendingDelete.value = ids
        confirmOpen.value = true
    }

    const destroy = () => router.delete(route('channel-dashboard.videos.destroy', {channel: props.channel.id}), {
        data: {ids: pendingDelete.value},
        preserveScroll: true,
        onStart: () => deleting.value = true,
        onSuccess: () => {
            toast.success(pendingDelete.value.length > 1 ? tc(':count video silindi', pendingDelete.value.length) : t('Video silindi'))
            confirmOpen.value = false
        },
        onError: () => toast.error(t('Videolar silinemedi.')),
        onFinish: () => deleting.value = false,
    })

    const date = new Intl.DateTimeFormat(intlLocale, {day: 'numeric', month: 'short', year: 'numeric'})
</script>

<template>
<ChannelDashboard :head-title="$t('İçerik')" :title="$t('Kanal içeriği')" :description="$tc(':count video', videos.total)">
    <template #actions>
        <Button :href="route('channel-dashboard.video.upload.index', {channel: channel.id})">
            <Upload class="size-4"/> {{ $t('Video yükle') }}
        </Button>
    </template>

    <div class="rounded-2xl border border-line bg-surface shadow-card">
        <!-- Araç çubuğu -->
        <div class="flex flex-wrap items-center gap-3 border-b border-line p-4">
            <label class="relative min-w-0 flex-1 basis-60">
                <span class="sr-only">{{ $t('Videolarda ara') }}</span>
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle"/>
                <input v-model="form.search" type="search" :placeholder="$t('Başlığa göre ara')"
                       class="h-10 w-full rounded-xl border border-line bg-canvas pr-3 pl-9 text-sm text-fg placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15">
            </label>

            <div class="flex rounded-xl bg-muted p-1" role="radiogroup" :aria-label="$t('Görünürlük')">
                <button v-for="option in visibilityOptions" :key="option.value" type="button" role="radio"
                        :aria-checked="form.visibility === option.value"
                        :class="form.visibility === option.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'"
                        class="h-8 rounded-lg px-3 text-sm font-medium transition"
                        @click="form.visibility = option.value">
                    {{ option.label }}
                </button>
            </div>

            <label class="flex items-center gap-2 text-sm text-fg-muted">
                {{ $t('Sırala') }}
                <select v-model="form.sort"
                        class="h-10 rounded-xl border border-line bg-canvas py-0 pr-8 pl-3 text-sm text-fg focus:border-accent focus:ring-3 focus:ring-accent/15">
                    <option value="newest">{{ $t('En yeni') }}</option>
                    <option value="oldest">{{ $t('En eski') }}</option>
                    <option value="views">{{ $t('En çok izlenen') }}</option>
                    <option value="title">{{ $t('Başlık (A-Z)') }}</option>
                </select>
            </label>
        </div>

        <!-- Toplu işlem çubuğu -->
        <div v-if="selected.length" class="flex items-center gap-3 border-b border-line bg-accent-soft px-4 py-2.5 text-sm">
            <span class="font-medium">{{ $tc(':count video seçildi', selected.length) }}</span>
            <Button variant="danger" size="sm" class="ml-auto" @click="askDelete([...selected])">
                <Trash2 class="size-4"/> {{ $t('Sil') }}
            </Button>
            <Button variant="ghost" size="sm" @click="selected = []">{{ $t('Seçimi kaldır') }}</Button>
        </div>

        <!-- Boş durumlar -->
        <div v-if="videos.data.length === 0" class="px-6 py-20 text-center">
            <template v-if="hasFilters">
                <p class="font-medium">{{ $t('Filtrelerle eşleşen video yok') }}</p>
                <Button variant="outline" size="sm" class="mt-4" @click="clearFilters"><X class="size-4"/> {{ $t('Filtreleri temizle') }}</Button>
            </template>
            <template v-else>
                <p class="font-medium">{{ $t('Henüz video yüklemediniz') }}</p>
                <p class="mt-1 text-sm text-fg-muted">{{ $t('Yüklediğiniz videolar burada listelenir.') }}</p>
                <Button class="mt-5" size="sm" :href="route('channel-dashboard.video.upload.index', {channel: channel.id})">
                    <Upload class="size-4"/> {{ $t('Video yükle') }}
                </Button>
            </template>
        </div>

        <!-- Tablo -->
        <!-- relative: tablodaki ekran okuyucu metinleri (sr-only) kaydırma alanının dışına taşmasın -->
        <div v-else class="relative overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs font-medium tracking-wide text-fg-subtle uppercase">
                    <tr class="border-b border-line">
                        <th class="w-12 py-3 pl-4">
                            <input type="checkbox" :checked="allSelected" :indeterminate="selected.length > 0 && !allSelected"
                                   @change="toggleAll" :aria-label="$t('Tümünü seç')"
                                   class="size-4 rounded border-line bg-surface text-accent focus:ring-accent">
                        </th>
                        <th class="py-3 pr-4">{{ $t('Video@@tekil') }}</th>
                        <th class="py-3 pr-4">{{ $t('Görünürlük') }}</th>
                        <th class="hidden py-3 pr-4 md:table-cell">{{ $t('Tarih') }}</th>
                        <th class="hidden py-3 pr-4 text-right lg:table-cell">{{ $t('İstatistikler') }}</th>
                        <th class="py-3 pr-4"><span class="sr-only">{{ $t('İşlemler') }}</span></th>
                    </tr>
                </thead>
                <tbody class="stagger divide-y divide-line">
                    <tr v-for="video in videos.data" :key="video.id"
                        :class="selected.includes(video.id) ? 'bg-accent-soft/50' : 'hover:bg-muted/50'"
                        class="group transition-colors">
                        <td class="py-3 pl-4 align-middle">
                            <input type="checkbox" :value="video.id" v-model="selected" :aria-label="$t(':title seç', {title: video.title})"
                                   class="size-4 rounded border-line bg-surface text-accent focus:ring-accent">
                        </td>
                        <td class="py-3 pr-4">
                            <div class="flex min-w-56 items-center gap-3 sm:min-w-72">
                                <Link :href="route('channel-dashboard.videos.edit', {video: video.id})" class="relative shrink-0">
                                    <VideoThumbnail :src="statusOf(video).video_thumbnail" :status="statusOf(video).transcode_status"
                                                    class="aspect-video w-24 rounded-lg sm:w-28">
                                        <span v-if="statusOf(video).duration" class="absolute right-1 bottom-1 rounded bg-black/80 px-1 text-[10px] font-semibold text-white tabular-nums">
                                            {{ formatDuration(statusOf(video).duration) }}
                                        </span>
                                    </VideoThumbnail>
                                </Link>
                                <div class="min-w-0">
                                    <Link :href="route('channel-dashboard.videos.edit', {video: video.id})"
                                          class="line-clamp-2 font-medium hover:underline">{{ video.title }}</Link>
                                    <p class="mt-0.5 line-clamp-1 text-xs text-fg-muted">{{ video.description || $t('Açıklama eklenmemiş') }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="py-3 pr-4">
                            <div class="flex items-center gap-3">
                                <SwitchRoot :model-value="visibility[video.id]"
                                            @update:model-value="value => setVisibility(video, value)"
                                            :disabled="!isPlayable(video)"
                                            :aria-label="$t(':name: herkese açık', {name: video.title})"
                                            class="relative h-5 w-9 shrink-0 rounded-full bg-muted-strong transition-colors data-[state=checked]:bg-emerald-500 disabled:opacity-50">
                                    <SwitchThumb class="block size-4 translate-x-0.5 rounded-full bg-white shadow transition-transform data-[state=checked]:translate-x-[18px]"/>
                                </SwitchRoot>
                                <VisibilityBadge :video="statusOf(video)"/>
                                <Button v-if="statusOf(video).transcode_status === 'failed'" variant="ghost" size="sm"
                                        :loading="retrying.has(video.id)" @click="retry(video.id)"
                                        :title="statusOf(video).transcode_error">
                                    <RefreshCw v-if="!retrying.has(video.id)" class="size-3.5"/> Tekrar dene
                                </Button>
                            </div>
                        </td>
                        <td class="hidden py-3 pr-4 whitespace-nowrap text-fg-muted md:table-cell">
                            {{ date.format(new Date(video.created_at)) }}
                        </td>
                        <td class="hidden py-3 pr-4 lg:table-cell">
                            <div class="flex items-center justify-end gap-4 text-fg-muted tabular-nums">
                                <span class="flex items-center gap-1" :title="$tc(':count görüntülenme', video.view_count)"><Eye class="size-3.5"/>{{ formatCompactNumber(video.view_count) }}</span>
                                <span class="flex items-center gap-1" :title="`${video.comments_count} yorum`"><MessageSquare class="size-3.5"/>{{ formatCompactNumber(video.comments_count) }}</span>
                                <span class="flex items-center gap-1" :title="$tc(':count beğeni', video.up_votes_count)"><ThumbsUp class="size-3.5"/>{{ formatCompactNumber(video.up_votes_count) }}</span>
                            </div>
                        </td>
                        <td class="py-3 pr-4">
                            <div class="flex justify-end gap-0.5 opacity-100 transition-opacity lg:opacity-0 lg:group-focus-within:opacity-100 lg:group-hover:opacity-100">
                                <Button variant="ghost" size="icon-sm" :href="route('channel-dashboard.videos.edit', {video: video.id})" :aria-label="$t('Düzenle')">
                                    <Pencil class="size-4"/>
                                </Button>
                                <Button variant="ghost" size="icon-sm" :href="route('channel-dashboard.videos.analytics', {video: video.id})"
                                        :aria-label="$t('Analiz')" :title="$t('Analiz')">
                                    <BarChart3 class="size-4"/>
                                </Button>
                                <a :href="route('view', {v: video.id})" target="_blank" rel="noopener" :aria-label="$t('Sitede aç')"
                                   class="inline-flex size-8 items-center justify-center rounded-full hover:bg-muted">
                                    <ExternalLink class="size-4"/>
                                </a>
                                <Button variant="ghost" size="icon-sm" :aria-label="$t('Sil')" @click="askDelete([video.id])">
                                    <Trash2 class="size-4"/>
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Sayfalama -->
        <nav v-if="videos.last_page > 1" :aria-label="$t('Sayfalama')"
             class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 text-sm">
            <p class="text-fg-muted">{{ videos.from }}–{{ videos.to }} / {{ videos.total }}</p>
            <div class="flex gap-1">
                <template v-for="(link, index) in videos.links" :key="index">
                    <Link v-if="link.url" :href="link.url" preserve-scroll preserve-state
                          :aria-current="link.active ? 'page' : undefined"
                          :aria-label="index === 0 ? $t('Önceki sayfa') : index === videos.links.length - 1 ? $t('Sonraki sayfa') : undefined"
                          :class="link.active ? 'bg-fg text-canvas' : 'hover:bg-muted'"
                          class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg px-2.5 font-medium">
                        {{ index === 0 ? '‹' : index === videos.links.length - 1 ? '›' : link.label }}
                    </Link>
                    <span v-else class="inline-flex h-8 min-w-8 items-center justify-center px-2.5 text-fg-subtle" aria-hidden="true">
                        {{ index === 0 ? '‹' : index === videos.links.length - 1 ? '›' : link.label }}
                    </span>
                </template>
            </div>
        </nav>
    </div>

    <ConfirmDialog v-model:open="confirmOpen" :loading="deleting" @confirm="destroy"
                   :title="pendingDelete.length > 1 ? $tc(':count video silinsin mi?', pendingDelete.length) : $t('Video silinsin mi?')"
                   :description="$t('Videolar; yorumları, beğenileri ve dosyalarıyla birlikte kalıcı olarak silinir. Bu işlem geri alınamaz.')"/>
</ChannelDashboard>
</template>
