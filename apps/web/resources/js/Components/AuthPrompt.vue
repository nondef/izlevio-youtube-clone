<script setup>
    import {reactive, ref, watch} from "vue";
    import {Link, router} from "@inertiajs/vue3";
    import {X} from "@lucide/vue";
    import {
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
    } from "reka-ui";
    import {useAuthPrompt} from "@Composables/useAuthPrompt.js";
    import Logo from "./Logo.vue";
    import Button from "./ui/Button.vue";
    import Input from "./ui/Input.vue";
    import {t} from "@Utils/i18n.js";

    const {open} = useAuthPrompt()

    const form = reactive({email: '', password: '', remember: false})
    const errors = ref({})
    const processing = ref(false)

    watch(open, value => {
        if (!value) {
            form.password = ''
            errors.value = {}
        }
    })

    // JSON ile giriş yapıp sayfayı yerinde yeniliyoruz; böylece kullanıcı
    // izlediği videodan ana sayfaya atılmıyor.
    const submit = async () => {
        processing.value = true
        errors.value = {}

        try {
            const {data} = await axios.post(route('login.store'), form)
            open.value = false

            // İki adımlı doğrulama açıksa giriş henüz tamamlanmadı; kod ekranına geç
            if (data?.two_factor) {
                router.visit(route('two-factor.login'))
                return
            }

            // Bileşenler yeniden kurulsun ki kullanıcının oyları/abonelikleri görünsün
            router.reload({preserveState: false, preserveScroll: true})
        } catch (error) {
            errors.value = error.response?.status === 422
                ? Object.fromEntries(Object.entries(error.response.data.errors).map(([key, value]) => [key, value[0]]))
                : {email: t('Giriş yapılamadı, lütfen tekrar deneyin.')}
        } finally {
            processing.value = false
        }
    }
</script>

<template>
<DialogRoot v-model:open="open">
    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay backdrop-blur-sm data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out sm:p-8">
            <DialogClose as-child>
                <Button variant="ghost" size="icon-sm" class="absolute top-3 right-3" :aria-label="$t('Kapat')">
                    <X class="size-4"/>
                </Button>
            </DialogClose>

            <Logo custom-class="size-10"/>
            <DialogTitle class="mt-5 text-xl font-bold tracking-tight">{{ $t('Devam etmek için giriş yapın') }}</DialogTitle>
            <DialogDescription class="mt-1.5 text-sm text-fg-muted">
                {{ $t('Beğenmek, yorum yapmak ve abone olmak için hesabınızla giriş yapın.') }}
            </DialogDescription>

            <form @submit.prevent="submit" class="mt-6 space-y-4">
                <Input id="auth-prompt-email" v-model="form.email" type="email" :label="$t('E-posta')" autocomplete="email"
                       required :error="errors.email"/>
                <Input id="auth-prompt-password" v-model="form.password" type="password" :label="$t('Parola')"
                       autocomplete="current-password" required :error="errors.password"/>

                <div class="flex items-center justify-between text-sm">
                    <label class="flex items-center gap-2">
                        <input v-model="form.remember" type="checkbox"
                               class="size-4 rounded border-line bg-surface text-accent focus:ring-accent">
                        {{ $t('Beni hatırla') }}
                    </label>
                    <Link :href="route('password.request')" class="font-medium text-fg-muted hover:text-fg">
                        {{ $t('Parolamı unuttum') }}
                    </Link>
                </div>

                <Button type="submit" class="w-full" :loading="processing">{{ $t('Giriş yap') }}</Button>
            </form>

            <p class="mt-6 text-center text-sm text-fg-muted">
                {{ $t('Hesabınız yok mu?') }}
                <Link :href="route('register')" class="font-semibold text-fg hover:underline">{{ $t('Kayıt olun') }}</Link>
            </p>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
