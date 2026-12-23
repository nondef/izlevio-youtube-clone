import {computed, watch} from "vue";
import {usePage} from "@inertiajs/vue3";
import * as store from "../Stores/uploadStore.js";
import {tc, t} from "@Utils/i18n.js";

/**
 * Video yükleme paneli için composable. Liste ve işlemler uygulama genelinde tektir
 * (bkz. Stores/uploadStore.js); bu yalnızca bileşene bağlar.
 *
 * Oturumdaki kullanıcıyı izler: sayfa yenilendiyse listesini geri kurar, çıkış yapıldıysa ya da
 * kullanıcı değiştiyse önceki listeyi kaldırır. Birden çok bileşen çağırabilir; liste yalnızca
 * kullanıcı değişince yeniden kurulur.
 */
export function useUploadManager() {
    const page = usePage()

    watch(() => page.props.auth?.user?.id, () => store.restore(page.props.auth), {immediate: true})

    // Panel / gösterge başlığı
    const summary = computed(() => {
        if (store.uploadingCount.value) return tc(':count video yükleniyor', store.uploadingCount.value)
        if (store.processingCount.value) return tc(':count video işleniyor', store.processingCount.value)
        if (store.failedCount.value) return tc(':count video başarısız oldu', store.failedCount.value)
        return t('Yüklemeler tamamlandı')
    })

    return {
        uploads: store.uploads,
        uploadingCount: store.uploadingCount,
        processingCount: store.processingCount,
        failedCount: store.failedCount,
        busy: store.busy,
        canClose: store.canClose,
        overallProgress: store.overallProgress,
        summary,
        start: store.start,
        resume: store.resume,
        cancel: store.cancel,
        dismiss: store.dismiss,
        retryTranscode: store.retryTranscode,
        clearFinished: store.clearFinished,
    }
}
