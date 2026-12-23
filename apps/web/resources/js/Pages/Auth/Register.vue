<script setup>
    import {computed} from "vue";
    import {Link, useForm} from "@inertiajs/vue3";
    import AuthLayout from "@/Layouts/AuthLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";
    import PasswordField from "@Components/ui/PasswordField.vue";

    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    })

    const mismatch = computed(() => form.password_confirmation && form.password !== form.password_confirmation)

    const submit = () => form.post(route('register.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    })
</script>

<template>
<AuthLayout :head-title="$t('Kayıt ol')" :title="$t('Hesap oluşturun')" :description="$t('Kayıt olduğunuzda adınızla bir kanal da otomatik olarak oluşturulur.')">
    <form class="space-y-5" @submit.prevent="submit">
        <Field v-model="form.name" :label="$t('Ad soyad')" autocomplete="name" autofocus required
               :placeholder="$t('Adınız ve soyadınız')" :error="form.errors.name"/>
        <Field v-model="form.email" :label="$t('E-posta')" type="email" autocomplete="email" required
               :placeholder="$t('ornek@eposta.com')" :error="form.errors.email"/>
        <PasswordField v-model="form.password" :label="$t('Parola')" autocomplete="new-password" required meter
                       :hint="$t('En az 8 karakter. Harf, rakam ve sembol karıştırmak güçlendirir.')" :error="form.errors.password"/>
        <PasswordField v-model="form.password_confirmation" :label="$t('Parola (tekrar)')" autocomplete="new-password" required
                       :error="form.errors.password_confirmation || (mismatch ? $t('Parolalar eşleşmiyor.') : '')"/>

        <Button type="submit" size="lg" class="w-full" :loading="form.processing" :disabled="mismatch">{{ $t('Hesap oluştur') }}</Button>
    </form>

    <template #footer>
        {{ $t('Zaten hesabınız var mı?') }}
        <Link :href="route('login')" class="font-semibold text-fg hover:underline">{{ $t('Giriş yapın') }}</Link>
    </template>
</AuthLayout>
</template>
