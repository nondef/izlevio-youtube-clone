<script setup>
    import {computed} from "vue";
    import {useForm} from "@inertiajs/vue3";
    import AuthLayout from "@/Layouts/AuthLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";
    import PasswordField from "@Components/ui/PasswordField.vue";

    const props = defineProps({
        email: String,
        token: String,
    })

    const form = useForm({
        token: props.token,
        email: props.email ?? '',
        password: '',
        password_confirmation: '',
    })

    const mismatch = computed(() => form.password_confirmation && form.password !== form.password_confirmation)

    const submit = () => form.post(route('password.update'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    })
</script>

<template>
<AuthLayout :head-title="$t('Parolayı sıfırla')" :title="$t('Yeni parola belirleyin')" :description="$t('Hesabınız için yeni ve güçlü bir parola seçin.')">
    <form class="space-y-5" @submit.prevent="submit">
        <Field v-model="form.email" :label="$t('E-posta')" type="email" autocomplete="email" required :error="form.errors.email"/>
        <PasswordField v-model="form.password" :label="$t('Yeni parola')" autocomplete="new-password" required autofocus meter
                       :error="form.errors.password"/>
        <PasswordField v-model="form.password_confirmation" :label="$t('Yeni parola (tekrar)')" autocomplete="new-password" required
                       :error="form.errors.password_confirmation || (mismatch ? $t('Parolalar eşleşmiyor.') : '')"/>
        <Button type="submit" size="lg" class="w-full" :loading="form.processing" :disabled="mismatch">{{ $t('Parolayı sıfırla') }}</Button>
    </form>
</AuthLayout>
</template>
