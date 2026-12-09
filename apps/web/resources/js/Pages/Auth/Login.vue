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
<AuthLayout head-title="Giriş yap" title="Tekrar hoş geldiniz" description="Hesabınıza giriş yapın ve kaldığınız yerden devam edin.">
    <form class="space-y-5" @submit.prevent="submit">
        <Field v-model="form.email" label="E-posta" type="email" autocomplete="email" autofocus required
               placeholder="ornek@eposta.com" :error="form.errors.email"/>

        <PasswordField v-model="form.password" label="Parola" autocomplete="current-password" required
                       :error="form.errors.password">
            <template #label-action>
                <Link :href="route('password.request')" class="text-sm font-medium text-accent hover:underline">Parolamı unuttum</Link>
            </template>
        </PasswordField>

        <label class="flex items-center gap-2.5 text-sm">
            <input v-model="form.remember" type="checkbox" class="size-4 rounded border-line bg-surface text-accent focus:ring-accent">
            Beni hatırla
        </label>

        <Button type="submit" size="lg" class="w-full" :loading="form.processing">Giriş yap</Button>
    </form>

    <template #footer>
        Hesabınız yok mu?
        <Link :href="route('register')" class="font-semibold text-fg hover:underline">Ücretsiz kayıt olun</Link>
    </template>
</AuthLayout>
</template>
