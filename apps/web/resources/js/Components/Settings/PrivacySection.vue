<script setup>
    import {ref, watch} from "vue";
    import {Link, router} from "@inertiajs/vue3";
    import {Trash2} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import Switch from "@Components/ui/Switch.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import {useToast} from "@Composables/useToast.js";

    const props = defineProps({
        // {watchHistoryPaused, historyCount}
        privacy: Object,
    })

    const toast = useToast()

    // ---- Geçmişi duraklat ----

    const paused = ref(props.privacy.watchHistoryPaused)
    watch(() => props.privacy.watchHistoryPaused, value => paused.value = value)

    const setPaused = value => {
        paused.value = value

        router.put(route('settings.privacy.update'), {watch_history_paused: value}, {
            preserveScroll: true,
            only: ['privacy'],
            onSuccess: () => toast.success(value ? 'İzleme geçmişi duraklatıldı' : 'İzleme geçmişi yeniden açıldı'),
            onError: () => {
                paused.value = !value
                toast.error('Ayar kaydedilemedi.')
            },
        })
    }

    // ---- Geçmişi temizle ----

    const confirmClear = ref(false)
    const clearing = ref(false)

    const clearHistory = async () => {
        clearing.value = true

        try {
            await axios.delete(route('feed.history.clear'))
            confirmClear.value = false
            router.reload({only: ['privacy'], preserveScroll: true})
            toast.success('İzleme geçmişi temizlendi')
        } catch (error) {
            toast.error(error)
        } finally {
            clearing.value = false
        }
    }
</script>

<template>
<section class="rounded-3xl border border-line bg-surface shadow-card" aria-labelledby="gizlilik-title">
    <div class="p-6 sm:p-8">
        <h2 id="gizlilik-title" class="text-lg font-bold">Gizlilik ve geçmiş</h2>
        <p class="mt-1 text-sm text-fg-muted">İzlediğiniz videoların hesabınızda nasıl tutulacağı.</p>

        <div class="mt-6 divide-y divide-line">
            <div class="flex items-start justify-between gap-6 pb-5">
                <div>
                    <p id="pause-history-label" class="text-sm font-semibold">İzleme geçmişini duraklat</p>
                    <p class="mt-1 text-sm text-fg-muted">
                        Açıkken izlediğiniz videolar geçmişinize eklenmez. Mevcut geçmişiniz silinmez.
                    </p>
                </div>
                <Switch :model-value="paused" aria-labelledby="pause-history-label" @update:model-value="setPaused"/>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 pt-5">
                <div>
                    <p class="text-sm font-semibold">İzleme geçmişini temizle</p>
                    <p class="mt-1 text-sm text-fg-muted">
                        Geçmişinizde {{ privacy.historyCount }} video var.
                        <Link :href="route('feed.history.index')" class="font-medium text-fg hover:underline">Geçmişi görüntüle</Link>
                    </p>
                </div>
                <Button variant="outline" :disabled="privacy.historyCount === 0" @click="confirmClear = true">
                    <Trash2 class="size-4"/>
                    Geçmişi temizle
                </Button>
            </div>
        </div>
    </div>

    <ConfirmDialog v-model:open="confirmClear"
                   :loading="clearing"
                   title="İzleme geçmişi temizlensin mi?"
                   description="İzlediğiniz tüm videolar geçmişinizden kaldırılır. Bu işlem geri alınamaz."
                   confirm-label="Geçmişi temizle"
                   @confirm="clearHistory"/>
</section>
</template>
