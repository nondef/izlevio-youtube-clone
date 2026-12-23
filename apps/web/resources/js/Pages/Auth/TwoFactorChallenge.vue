<script setup>
    import {nextTick, ref, watch} from "vue";
    import {Link, useForm} from "@inertiajs/vue3";
    import {KeyRound, Smartphone} from "@lucide/vue";
    import AuthLayout from "@/Layouts/AuthLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";

    const recovery = ref(false)
    const codeInput = ref(null)

    const form = useForm({
        code: '',
        recovery_code: '',
    })

    const submit = () => form
        .transform(data => recovery.value ? {recovery_code: data.recovery_code} : {code: data.code})
        .post(route('two-factor.login.store'), {
            onError: () => form.reset('code'),
        })

    // Yalnızca rakam; 6 hane tamamlanınca otomatik gönder
    watch(() => form.code, value => {
        const digits = value.replace(/\D/g, '').slice(0, 6)
        if (digits !== value) form.code = digits
        if (digits.length === 6 && !form.processing) submit()
    })

    const toggle = async () => {
        recovery.value = !recovery.value
        form.clearErrors()
        form.reset()
        await nextTick()
        document.querySelector('main input')?.focus()
    }
</script>

<template>
<AuthLayout :head-title="$t('İki adımlı doğrulama')" :title="$t('Kimliğinizi doğrulayın')"
            :description="recovery
                ? $t('Hesabınızı korumak için kaydettiğiniz kurtarma kodlarından birini girin.')
                : $t('Doğrulama uygulamanızdaki 6 haneli kodu girin.')">
    <form class="space-y-5" @submit.prevent="submit">
        <!-- Kod ile kurtarma kodu alanı birbirine yumuşakça dönüşür -->
        <Transition name="reveal" mode="out-in">
        <div v-if="!recovery">
            <label for="two-factor-code" class="mb-1.5 block text-sm font-medium">{{ $t('Doğrulama kodu') }}</label>
            <input id="two-factor-code" ref="codeInput" v-model="form.code" autofocus
                   inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="••••••"
                   :aria-invalid="!!form.errors.code || undefined"
                   :class="form.code.length === 6 && 'border-accent ring-1 ring-accent'"
                   class="h-16 w-full rounded-2xl border border-line bg-canvas text-center transition-[border-color,box-shadow] font-mono text-3xl tracking-[0.6em] text-fg placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15 aria-invalid:border-red-500">
            <!-- Girilen hane sayısı: her hanede bir nokta dolar -->
            <div class="mt-3 flex justify-center gap-1.5" aria-hidden="true">
                <span v-for="n in 6" :key="n" :class="n <= form.code.length ? 'scale-100 bg-accent' : 'scale-75 bg-muted-strong'"
                      class="size-1.5 rounded-full transition-[scale,background-color] duration-200"></span>
            </div>
            <Transition name="reveal">
                <p v-if="form.errors.code" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ form.errors.code }}</p>
            </Transition>
        </div>

        <Field v-else v-model="form.recovery_code" :label="$t('Kurtarma kodu')" autocomplete="one-time-code" autofocus
               placeholder="xxxxxxxxxx-xxxxxxxxxx" spellcheck="false" :error="form.errors.recovery_code"/>
        </Transition>

        <Button type="submit" size="lg" class="w-full" :loading="form.processing"
                :disabled="recovery ? !form.recovery_code : form.code.length !== 6">
            {{ $t('Doğrula') }}
        </Button>
    </form>

    <button type="button" @click="toggle"
            class="mt-6 flex w-full items-center justify-center gap-2 text-sm font-medium text-fg-muted hover:text-fg">
        <Transition name="icon-swap" mode="out-in">
            <Smartphone v-if="recovery" class="size-4"/>
            <KeyRound v-else class="size-4"/>
        </Transition>
        <Transition name="count" mode="out-in">
            <span :key="recovery">{{ recovery ? $t('Doğrulama uygulamasını kullan') : $t('Bunun yerine kurtarma kodu kullan') }}</span>
        </Transition>
    </button>

    <template #footer>
        <Link :href="route('login')" class="font-semibold text-fg hover:underline">{{ $t('Giriş sayfasına dön') }}</Link>
    </template>
</AuthLayout>
</template>
