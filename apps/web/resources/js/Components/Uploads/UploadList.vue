<script setup>
    import {Link} from "@inertiajs/vue3";
    import {Pencil, RefreshCw, X} from "@lucide/vue";
    import VideoThumbnail from "@Components/Studio/VideoThumbnail.vue";
    import {useUploadManager} from "@Composables/useUploadManager.js";
    import {t} from "@Utils/i18n.js";

    const {uploads, cancel, dismiss, resume, retryTranscode} = useUploadManager()

    // Küçük resim: yüklenirken ve işlenirken yer tutucu, yükleme başarısızsa uyarı
    const thumbnailStatus = item => {
        if (item.state === 'uploading') return 'uploading'
        if (item.state === 'failed') return 'failed'
        if (item.state === 'canceled') return null
        return item.transcode.status
    }

    // Satırda gösterilecek durum
    const describe = item => {
        if (item.state === 'uploading') return {text: t('Yükleniyor %:percent', {percent: item.progress}), progress: item.progress, tone: 'accent'}
        if (item.state === 'canceled') return {text: t('İptal edildi'), tone: 'muted'}
        if (item.state === 'failed') return {text: item.error, tone: 'error'}

        switch (item.transcode.status) {
            case 'ready': return {text: t('İzlenmeye hazır'), tone: 'success'}
            case 'failed': return {text: item.transcode.error || t('İşlenemedi'), tone: 'error'}
            case 'processing': return {
                text: item.transcode.playable ? t('İzlenebilir · diğer kaliteler %:percent', {percent: item.transcode.progress}) : t('İşleniyor %:percent', {percent: item.transcode.progress}),
                progress: item.transcode.progress,
                tone: 'muted',
            }
            default: return {text: t('Sırada bekliyor'), progress: 0, tone: 'muted'}
        }
    }
</script>

<template>
<ul class="max-h-80 divide-y divide-line overflow-y-auto scrollbar-thin">
    <li v-for="item in uploads" :key="item.key" class="flex items-center gap-3 px-4 py-3">
        <VideoThumbnail :src="item.transcode.thumbnail" :status="thumbnailStatus(item)" icon-class="size-4"
                        class="aspect-video w-16 shrink-0 rounded-md"/>

        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium" :title="item.fileName">{{ item.video?.title ?? item.fileName }}</p>
            <p :class="{
                   'text-red-600 dark:text-red-400': describe(item).tone === 'error',
                   'text-emerald-600 dark:text-emerald-400': describe(item).tone === 'success',
                   'text-fg-muted': ['muted', 'accent'].includes(describe(item).tone),
               }"
               class="truncate text-xs" :title="describe(item).text">
                {{ describe(item).text }}
            </p>
            <div v-if="describe(item).progress !== undefined" class="mt-1.5 h-1 overflow-hidden rounded-full bg-muted">
                <div :class="describe(item).tone === 'accent' ? 'bg-accent' : 'bg-fg-subtle'"
                     class="h-full rounded-full transition-[width] duration-300"
                     :style="{width: `${describe(item).progress}%`}"></div>
            </div>
        </div>

        <div class="flex shrink-0 items-center">
            <button v-if="item.state === 'uploading'" type="button" @click="cancel(item)"
                    class="rounded-full p-1.5 text-fg-muted hover:bg-muted hover:text-fg" :aria-label="$t('Yüklemeyi iptal et')">
                <X class="size-4"/>
            </button>
            <button v-else-if="item.state === 'failed' && item.uploadId" type="button" @click="resume(item)"
                    class="rounded-full p-1.5 text-fg-muted hover:bg-muted hover:text-fg" :aria-label="$t('Yüklemeye devam et')" :title="$t('Devam et')">
                <RefreshCw class="size-4"/>
            </button>
            <template v-else-if="item.video">
                <button v-if="item.transcode.status === 'failed'" type="button" @click="retryTranscode(item)"
                        class="rounded-full p-1.5 text-fg-muted hover:bg-muted hover:text-fg" :aria-label="$t('Tekrar dene')">
                    <RefreshCw class="size-4"/>
                </button>
                <Link :href="route('channel-dashboard.videos.edit', {video: item.video.id})"
                      class="rounded-full p-1.5 text-fg-muted hover:bg-muted hover:text-fg" :aria-label="$t('Ayrıntıları düzenle')">
                    <Pencil class="size-4"/>
                </Link>
            </template>
            <button v-if="item.state !== 'uploading'" type="button" @click="dismiss(item)"
                    class="rounded-full p-1.5 text-fg-muted hover:bg-muted hover:text-fg" :aria-label="$t('Listeden kaldır')">
                <X class="size-4"/>
            </button>
        </div>
    </li>
</ul>
</template>
