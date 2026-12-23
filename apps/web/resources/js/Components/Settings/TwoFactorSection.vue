<script setup>
    import {computed, ref} from "vue";
    import {router} from "@inertiajs/vue3";
    import {useClipboard} from "@vueuse/core";
    import {Copy, KeyRound, RefreshCw, ShieldCheck, ShieldOff, Smartphone} from "@lucide/vue";
    import {
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
    } from "reka-ui";
    import Button from "@Components/ui/Button.vue";
    import PasswordField from "@Components/ui/PasswordField.vue";
    import {usePasswordConfirmation} from "@Composables/usePasswordConfirmation.js";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        // {enabled: Boolean, confirmed: Boolean}
        status: {
            type: Object,
            required: true,
        },
    })

    const toast = useToast()
    const confirmation = usePasswordConfirmation()
    const {copy} = useClipboard({legacy: true})

    const busy = ref(false)
    const qrSvg = ref('')
    const secretKey = ref('')
    const code = ref('')
    const codeError = ref('')
    const recoveryCodes = ref([])

    // 'off' | 'setup' (QR gösteriliyor, kod bekleniyor) | 'on'
    const state = computed(() => !props.status.enabled ? 'off' : props.status.confirmed ? 'on' : 'setup')

    const refresh = () => router.reload({only: ['twoFactor']})

    // İşlem, parola onayı gerekiyorsa diyalogdan sonra çalışır; hatalarını kendisi yakalar
    const run = async action => {
        const guarded = async () => {
            busy.value = true
            try {
                await action()
            } catch (error) {
                toast.error(error)
            } finally {
                busy.value = false
            }
        }

        try {
            await confirmation.confirmThen(guarded)
        } catch (error) {
            toast.error(error)
        }
    }

    const loadSetup = async () => {
        const [qr, key] = await Promise.all([
            axios.get(route('two-factor.qr-code')),
            axios.get(route('two-factor.secret-key')),
        ])
        qrSvg.value = qr.data.svg
        secretKey.value = key.data.secretKey
    }

    const enable = () => run(async () => {
        await axios.post(route('two-factor.enable'))
        await loadSetup()
        refresh()
    })

    // Kurulum yarıda kaldıysa (sayfa yenilendi vb.) QR'ı tekrar göster
    const resumeSetup = () => run(loadSetup)

    const confirmCode = () => run(async () => {
        codeError.value = ''
        try {
            await axios.post(route('two-factor.confirm'), {code: code.value})
        } catch (error) {
            codeError.value = error.response?.data?.errors?.code?.[0] ?? t('Kod doğrulanamadı.')
            return
        }
        code.value = ''
        qrSvg.value = ''
        await showRecoveryCodes()
        toast.success(t('İki adımlı doğrulama etkinleştirildi'))
        refresh()
    })

    const showRecoveryCodes = () => run(async () => {
        recoveryCodes.value = (await axios.get(route('two-factor.recovery-codes'))).data
    })

    const regenerateRecoveryCodes = () => run(async () => {
        await axios.post(route('two-factor.regenerate-recovery-codes'))
        recoveryCodes.value = (await axios.get(route('two-factor.recovery-codes'))).data
        toast.success(t('Yeni kurtarma kodları oluşturuldu; eskileri artık geçersiz'))
    })

    const disable = () => run(async () => {
        await axios.delete(route('two-factor.disable'))
        qrSvg.value = ''
        recoveryCodes.value = []
        toast.success(t('İki adımlı doğrulama kapatıldı'))
        refresh()
    })

    const copyCodes = async () => {
        await copy(recoveryCodes.value.join('\n'))
        toast.success(t('Kurtarma kodları kopyalandı'))
    }
</script>

<template>
<section class="rounded-3xl border border-line bg-surface shadow-card" aria-labelledby="two-factor-title">
    <div class="p-6 sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="two-factor-title" class="text-lg font-bold">{{ $t('İki adımlı doğrulama') }}</h2>
                <p class="mt-1 max-w-xl text-sm text-fg-muted">
                    {{ $t('Girişte parolanıza ek olarak doğrulama uygulamanızdaki (Google Authenticator, 1Password vb.) kodu ister.') }}
                </p>
            </div>
            <span :class="state === 'on' ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400' : 'bg-muted text-fg-muted'"
                  class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold">
                <ShieldCheck v-if="state === 'on'" class="size-3.5"/>
                <ShieldOff v-else class="size-3.5"/>
                {{ state === 'on' ? $t('Etkin') : state === 'setup' ? $t('Kurulum bekliyor') : $t('Kapalı') }}
            </span>
        </div>

        <!-- Kurulum: QR + kod -->
        <Transition name="reveal">
        <div v-if="state === 'setup'" class="mt-6">
            <div v-if="qrSvg" class="grid grid-cols-1 gap-6 sm:grid-cols-[auto_minmax(0,1fr)]">
                <div class="w-fit rounded-2xl bg-white p-3" v-html="qrSvg" :aria-label="$t('Doğrulama uygulaması için QR kodu')" role="img"></div>
                <div>
                    <ol class="list-decimal space-y-1 pl-5 text-sm text-fg-muted">
                        <li>{{ $t('Doğrulama uygulamanızla QR kodu tarayın.') }}</li>
                        <li>{{ $t('Tarayamıyorsanız anahtarı elle girin.') }}</li>
                        <li>{{ $t('Uygulamanın gösterdiği 6 haneli kodu yazın.') }}</li>
                    </ol>
                    <p class="mt-3 rounded-xl bg-muted px-3 py-2 font-mono text-sm break-all">{{ secretKey }}</p>
                    <form class="mt-4 flex flex-wrap items-start gap-2" @submit.prevent="confirmCode">
                        <div>
                            <label for="two-factor-setup-code" class="sr-only">{{ $t('Doğrulama kodu') }}</label>
                            <input id="two-factor-setup-code" v-model="code" inputmode="numeric" autocomplete="one-time-code"
                                   maxlength="6" placeholder="123456" :aria-invalid="!!codeError || undefined"
                                   class="h-10 w-36 rounded-xl border border-line bg-canvas text-center font-mono tracking-[0.3em] text-fg focus:border-accent focus:ring-3 focus:ring-accent/15 aria-invalid:border-red-500">
                            <Transition name="reveal">
                                <p v-if="codeError" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ codeError }}</p>
                            </Transition>
                        </div>
                        <Button type="submit" :loading="busy" :disabled="code.length !== 6">{{ $t('Doğrula ve etkinleştir') }}</Button>
                    </form>
                </div>
            </div>
            <div v-else class="flex flex-wrap items-center gap-3 rounded-2xl bg-muted p-4 text-sm">
                <Smartphone class="size-5 text-fg-muted"/>
                <span class="flex-1">{{ $t('Kurulum tamamlanmadı.') }}</span>
                <Button size="sm" :loading="busy" @click="resumeSetup">{{ $t('QR kodu göster') }}</Button>
            </div>
        </div>
        </Transition>

        <!-- Kurtarma kodları -->
        <Transition name="reveal">
        <div v-if="recoveryCodes.length" class="mt-6 rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 sm:p-5">
            <p class="text-sm font-semibold">{{ $t('Kurtarma kodlarınız') }}</p>
            <p class="mt-1 text-sm text-fg-muted">
                {{ $t('Bunları güvenli bir yerde saklayın. Telefonunuza erişemezseniz her biri bir kez giriş için kullanılabilir.') }}
            </p>
            <ul class="mt-4 grid grid-cols-1 gap-1.5 font-mono text-sm sm:grid-cols-2">
                <li v-for="recoveryCode in recoveryCodes" :key="recoveryCode" class="rounded-lg bg-surface px-3 py-1.5">{{ recoveryCode }}</li>
            </ul>
            <Button variant="outline" size="sm" class="mt-4" @click="copyCodes"><Copy class="size-4"/> {{ $t('Kodları kopyala') }}</Button>
        </div>
        </Transition>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2 rounded-b-3xl border-t border-line bg-muted/40 px-6 py-4 sm:px-8">
        <template v-if="state === 'off'">
            <Button :loading="busy" @click="enable"><ShieldCheck class="size-4"/> {{ $t('Etkinleştir') }}</Button>
        </template>
        <template v-else-if="state === 'setup'">
            <Button variant="ghost" :disabled="busy" @click="disable">{{ $t('Kurulumu iptal et') }}</Button>
        </template>
        <template v-else>
            <Button v-if="!recoveryCodes.length" variant="outline" :disabled="busy" @click="showRecoveryCodes">
                <KeyRound class="size-4"/> {{ $t('Kurtarma kodlarını göster') }}
            </Button>
            <Button v-else variant="outline" :disabled="busy" @click="regenerateRecoveryCodes">
                <RefreshCw class="size-4"/> {{ $t('Yeni kodlar oluştur') }}
            </Button>
            <Button variant="danger" :disabled="busy" @click="disable"><ShieldOff class="size-4"/> {{ $t('Devre dışı bırak') }}</Button>
        </template>
    </div>

    <!-- Parola onayı -->
    <DialogRoot v-model:open="confirmation.open.value">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
            <DialogContent class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
                <DialogTitle class="text-lg font-bold">{{ $t('Parolanızı onaylayın') }}</DialogTitle>
                <DialogDescription class="mt-2 text-sm text-fg-muted">{{ $t('Güvenlik ayarlarını değiştirmeden önce parolanızı girin.') }}</DialogDescription>
                <form class="mt-5" @submit.prevent="confirmation.submit">
                    <PasswordField v-model="confirmation.password.value" :label="$t('Parola')" autocomplete="current-password"
                                   required autofocus :error="confirmation.error.value"/>
                    <div class="mt-6 flex justify-end gap-2">
                        <DialogClose as-child><Button variant="ghost">{{ $t('Vazgeç') }}</Button></DialogClose>
                        <Button type="submit" :loading="confirmation.processing.value" :disabled="!confirmation.password.value">{{ $t('Onayla') }}</Button>
                    </div>
                </form>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</section>
</template>
