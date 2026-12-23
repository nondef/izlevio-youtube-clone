<script setup>
    import {computed, ref, watch} from "vue";
    import {useForm, usePage} from "@inertiajs/vue3";
    import {
        AlertDialogCancel,
        AlertDialogContent,
        AlertDialogDescription,
        AlertDialogOverlay,
        AlertDialogPortal,
        AlertDialogRoot,
        AlertDialogTitle,
    } from "reka-ui";
    import {TriangleAlert} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";
    import {useToast} from "@Composables/useToast.js";
    import {clearOfflineData} from "@Services/offlineDownloads.js";
    import {leavePrivateChannels} from "@Services/realtime.js";
    import {t} from "@Utils/i18n.js";

    defineProps({
        // {videos, playlists}
        summary: Object,
    })

    const page = usePage()
    const toast = useToast()
    const channel = computed(() => page.props.auth.channel)

    const open = ref(false)
    const understood = ref(false)
    const form = useForm({password: ''})

    watch(open, value => {
        if (!value) {
            form.reset()
            form.clearErrors()
            understood.value = false
        }
    })

    const destroy = () => form.delete(route('settings.account.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            leavePrivateChannels()
            clearOfflineData()
            toast.success(t('Hesabınız silindi'))
        },
        onError: () => form.reset(),
    })
</script>

<template>
<section class="rounded-3xl border border-red-500/40 bg-surface p-6 sm:p-8" aria-labelledby="hesap-sil-title">
    <h2 id="hesap-sil-title" class="text-lg font-bold text-red-600 dark:text-red-400">{{ $t('Hesabı sil') }}</h2>
    <p class="mt-1 text-sm text-fg-muted">{{ $t('Hesabınız ve ona bağlı her şey kalıcı olarak silinir. Bu işlem geri alınamaz.') }}</p>

    <ul class="mt-5 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
        <li v-if="channel" class="rounded-xl bg-muted/60 px-4 py-3">
            <span class="font-semibold">{{ channel.name }}</span> {{ $tc('kanalı ve :count video', summary.videos) }}
        </li>
        <li class="rounded-xl bg-muted/60 px-4 py-3">{{ $t('Yorumlarınız, beğenileriniz ve abonelikleriniz') }}</li>
        <li class="rounded-xl bg-muted/60 px-4 py-3">{{ $tc(':count oynatma listesi ve “Daha sonra izle”', summary.playlists) }}</li>
        <li class="rounded-xl bg-muted/60 px-4 py-3">{{ $t('İzleme geçmişiniz ve bu tarayıcıdaki indirilenler') }}</li>
    </ul>

    <div class="mt-6 flex justify-end">
        <Button variant="danger" @click="open = true">{{ $t('Hesabımı sil') }}</Button>
    </div>

    <AlertDialogRoot v-model:open="open">
        <AlertDialogPortal>
            <AlertDialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
            <AlertDialogContent class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
                <div class="flex size-11 items-center justify-center rounded-xl bg-red-500/12 text-red-600 dark:text-red-400">
                    <TriangleAlert class="size-5"/>
                </div>
                <AlertDialogTitle class="mt-4 text-lg font-bold">{{ $t('Hesabınız kalıcı olarak silinsin mi?') }}</AlertDialogTitle>
                <AlertDialogDescription class="mt-2 text-sm text-fg-muted">
                    {{ $t('Kanalınız, videolarınız ve tüm verileriniz silinir. Silinen hesap geri getirilemez.') }}
                    {{ $t('Devam etmek için parolanızı girin.') }}
                </AlertDialogDescription>

                <form class="mt-5 space-y-4" @submit.prevent="destroy">
                    <Field v-model="form.password" :label="$t('Parola')" type="password" autocomplete="current-password"
                           required :error="form.errors.password"/>

                    <label class="flex cursor-pointer items-start gap-3 text-sm">
                        <input v-model="understood" type="checkbox" class="mt-0.5 size-4 rounded accent-red-600">
                        <span>{{ $t('Bu işlemin geri alınamayacağını anlıyorum.') }}</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2">
                        <AlertDialogCancel as-child>
                            <Button variant="ghost">{{ $t('Vazgeç') }}</Button>
                        </AlertDialogCancel>
                        <Button type="submit" variant="danger" :loading="form.processing"
                                :disabled="!form.password || !understood">
                            {{ $t('Hesabı kalıcı olarak sil') }}
                        </Button>
                    </div>
                </form>
            </AlertDialogContent>
        </AlertDialogPortal>
    </AlertDialogRoot>
</section>
</template>
