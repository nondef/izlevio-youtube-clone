<script setup>
    import {computed} from "vue";
    import {Ban, CircleAlert, Clock, Globe, Loader2, Lock} from "@lucide/vue";

    const props = defineProps({
        // {is_published, transcode_status, processing_percentage, playable_at, transcode_error, blocked_at}
        video: {
            type: Object,
            required: true,
        },
    })

    const state = computed(() => {
        const status = props.video.transcode_status ?? 'ready'

        // Yönetimce kaldırıldı: yayın durumundan bağımsız, izleyiciler göremez
        if (props.video.blocked_at) {
            return {label: 'Kaldırıldı', icon: Ban, class: 'bg-red-500/12 text-red-700 dark:text-red-400', title: 'Topluluk kuralları nedeniyle kaldırıldı'}
        }

        if (status === 'failed') {
            return {label: 'İşlenemedi', icon: CircleAlert, class: 'bg-red-500/12 text-red-700 dark:text-red-400', title: props.video.transcode_error}
        }

        if (status === 'pending' || status === 'queued') {
            return {label: 'Sırada', icon: Clock, class: 'bg-amber-500/12 text-amber-700 dark:text-amber-400'}
        }

        if (status === 'processing') {
            // İlk kalite hazırsa video izlenebilir; daha yüksek kaliteler arkadan eklenir
            const title = props.video.playable_at ? 'İzlenebilir; daha yüksek kaliteler hazırlanıyor' : undefined
            return {label: `İşleniyor %${props.video.processing_percentage ?? 0}`, icon: Loader2, class: 'bg-amber-500/12 text-amber-700 dark:text-amber-400', spin: true, title}
        }

        return props.video.is_published
            ? {label: 'Herkese açık', icon: Globe, class: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400'}
            : {label: 'Gizli', icon: Lock, class: 'bg-muted text-fg-muted'}
    })
</script>

<template>
<span :class="state.class" :title="state.title" class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium whitespace-nowrap">
    <component :is="state.icon" class="size-3" :class="state.spin && 'animate-spin'"/>
    {{ state.label }}
</span>
</template>
