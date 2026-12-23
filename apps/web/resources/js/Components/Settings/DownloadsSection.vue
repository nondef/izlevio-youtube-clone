<script setup>
    import {onMounted, ref} from "vue";
    import {HardDrive, Trash2} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import {useToast} from "@Composables/useToast.js";
    import {downloadQuality} from "@Composables/usePlayerPreferences.js";
    import {formatBytes} from "@Utils/format.js";
    import {offlineSupported} from "@Services/offlineDownloads.js";
    import {useOfflineDownloads} from "@Composables/useOfflineDownloads.js";
    import {t} from "@Utils/i18n.js";

    const toast = useToast()
    const {list, totalBytes, remove} = useOfflineDownloads()

    const qualities = [
        {value: 'ask', label: t('Her seferinde sor')},
        {value: 1080, label: '1080p'},
        {value: 720, label: '720p'},
        {value: 480, label: '480p'},
        {value: 360, label: '360p (az yer kaplar)'},
    ]

    const quota = ref(null)
    onMounted(async () => quota.value = (await navigator.storage?.estimate?.())?.quota ?? null)

    const usedPercent = () => quota.value ? Math.min(100, totalBytes.value / quota.value * 100) : 0

    const confirmClear = ref(false)
    const clearing = ref(false)

    const clearAll = async () => {
        clearing.value = true
        await Promise.all(list.value.map(item => remove(item.id)))
        clearing.value = false
        confirmClear.value = false
        toast.success(t('Tüm indirilenler silindi'))
    }
</script>

<template>
<section class="rounded-3xl border border-line bg-surface shadow-card p-6 sm:p-8" aria-labelledby="indirmeler-title">
    <h2 id="indirmeler-title" class="text-lg font-bold">{{ $t('İndirmeler') }}</h2>
    <p class="mt-1 text-sm text-fg-muted">{{ $t('İndirilen videolar ve bu tercih yalnızca bu tarayıcıda saklanır.') }}</p>

    <p v-if="!offlineSupported" class="mt-6 rounded-2xl bg-muted p-4 text-sm text-fg-muted">
        {{ $t('Bu tarayıcı video indirmeyi desteklemiyor.') }}
    </p>

    <div v-else class="mt-6 divide-y divide-line">
        <label class="flex flex-col gap-2 pb-5 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
            <span>
                <span class="block text-sm font-semibold">{{ $t('İndirme kalitesi') }}</span>
                <span class="mt-1 block text-sm text-fg-muted">{{ $t('Bir kalite seçerseniz “İndir” butonu sormadan indirmeye başlar.') }}</span>
            </span>
            <select v-model="downloadQuality"
                    class="h-10 w-full rounded-xl border border-line bg-canvas pr-8 pl-3 text-sm focus:border-accent focus:ring-3 focus:ring-accent/15 sm:w-56">
                <option v-for="quality in qualities" :key="quality.value" :value="quality.value">{{ quality.label }}</option>
            </select>
        </label>

        <div class="pt-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-muted text-fg-muted">
                        <HardDrive class="size-5"/>
                    </span>
                    <div>
                        <p class="text-sm font-semibold">{{ $tc(':count video', list.length) }} · {{ formatBytes(totalBytes) }}</p>
                        <p v-if="quota" class="text-xs text-fg-muted">{{ $t('Tarayıcının bu siteye ayırdığı alan: :size', {size: formatBytes(quota)}) }}</p>
                    </div>
                </div>
                <div class="flex gap-2">
                    <Button variant="ghost" :href="route('feed.downloads.index')">{{ $t('İndirilenler') }}</Button>
                    <Button variant="outline" :disabled="list.length === 0" @click="confirmClear = true">
                        <Trash2 class="size-4"/>
                        {{ $t('Tümünü sil') }}
                    </Button>
                </div>
            </div>

            <div v-if="quota" class="mt-4 h-2 overflow-hidden rounded-full bg-muted" role="progressbar"
                 :aria-valuenow="Math.round(usedPercent())" aria-valuemin="0" aria-valuemax="100" :aria-label="$t('Kullanılan alan')">
                <div class="h-full min-w-1 rounded-full bg-accent" :style="{width: `${usedPercent()}%`}"></div>
            </div>
        </div>
    </div>

    <ConfirmDialog v-model:open="confirmClear"
                   :loading="clearing"
                   :title="$t('Tüm indirilenler silinsin mi?')"
                   :description="$t('Bu tarayıcıya indirdiğiniz tüm videolar silinir. İnternet varken yeniden indirebilirsiniz.')"
                   :confirm-label="$t('Tümünü sil')"
                   @confirm="clearAll"/>
</section>
</template>
