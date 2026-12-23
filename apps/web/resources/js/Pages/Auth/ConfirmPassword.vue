<script setup>
    import {useForm} from "@inertiajs/vue3";
    import {ShieldCheck} from "@lucide/vue";
    import AuthLayout from "@/Layouts/AuthLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import PasswordField from "@Components/ui/PasswordField.vue";

    const form = useForm({password: ''})

    const submit = () => form.post(route('password.confirm.store'), {
        onFinish: () => form.reset(),
    })
</script>

<template>
<AuthLayout :head-title="$t('Parolayı onayla')" :title="$t('Parolanızı onaylayın')"
            :description="$t('Bu güvenli bir alan. Devam etmeden önce parolanızı tekrar girin.')">
    <form class="space-y-5" @submit.prevent="submit">
        <PasswordField v-model="form.password" :label="$t('Parola')" autocomplete="current-password" required autofocus
                       :error="form.errors.password"/>
        <Button type="submit" size="lg" class="w-full" :loading="form.processing">
            <ShieldCheck class="size-4"/> Onayla
        </Button>
    </form>
</AuthLayout>
</template>
