<script setup>
    import {Link, useForm} from "@inertiajs/vue3";
    import AuthLayout from "@/Layouts/AuthLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";
    import PasswordField from "@Components/ui/PasswordField.vue";

    const form = useForm({
        email: '',
        password: '',
        remember: false,
    })

    const submit = () => form.post(route('login.store'), {
        onFinish: () => form.reset('password'),
    })
</script>

<template>
<AuthLayout :head-title="$t('Giriş yap')" :title="$t('Tekrar hoş geldiniz')" :description="$t('Hesabınıza giriş yapın ve kaldığınız yerden devam edin.')">
    <form class="space-y-5" @submit.prevent="submit">
        <Field v-model="form.email" :label="$t('E-posta')" type="email" autocomplete="email" autofocus required
               placeholder="ornek@eposta.com" :error="form.errors.email"/>

        <PasswordField v-model="form.password" :label="$t('Parola')" autocomplete="current-password" required
                       :error="form.errors.password">
            <template #label-action>
                <Link :href="route('password.request')" class="text-sm font-medium text-accent hover:underline">{{ $t('Parolamı unuttum') }}</Link>
            </template>
        </PasswordField>

        <label class="flex items-center gap-2.5 text-sm">
            <input v-model="form.remember" type="checkbox" class="size-4 rounded border-line bg-surface text-accent focus:ring-accent">
            {{ $t('Beni hatırla') }}
        </label>

        <Button type="submit" size="lg" class="w-full" :loading="form.processing">{{ $t('Giriş yap') }}</Button>
    </form>

    <template #footer>
        {{ $t('Hesabınız yok mu?') }}
        <Link :href="route('register')" class="font-semibold text-fg hover:underline">{{ $t('Ücretsiz kayıt olun') }}</Link>
    </template>
</AuthLayout>
</template>
