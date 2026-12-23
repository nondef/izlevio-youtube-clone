<script setup>
    import {Link, useForm, usePage} from "@inertiajs/vue3";
    import {ArrowLeft, MailCheck} from "@lucide/vue";
    import AuthLayout from "@/Layouts/AuthLayout.vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";

    const page = usePage()
    const form = useForm({email: ''})

    const submit = () => form.post(route('password.email'))
</script>

<template>
<AuthLayout :head-title="$t('Parolamı unuttum')" :title="$t('Parolanızı mı unuttunuz?')"
            :description="$t('E-posta adresinizi girin, size parolanızı sıfırlamanız için bir bağlantı gönderelim.')">
    <form class="space-y-5" @submit.prevent="submit">
        <Field v-model="form.email" :label="$t('E-posta')" type="email" autocomplete="email" autofocus required
               placeholder="ornek@eposta.com" :error="form.errors.email"/>
        <Button type="submit" size="lg" class="w-full" :loading="form.processing">
            <MailCheck class="size-4"/>
            {{ page.props.flash?.status ? $t('Bağlantıyı tekrar gönder') : $t('Sıfırlama bağlantısı gönder') }}
        </Button>
    </form>

    <template #footer>
        <Link :href="route('login')" class="inline-flex items-center gap-1.5 font-semibold text-fg hover:underline">
            <ArrowLeft class="size-4"/> {{ $t('Giriş sayfasına dön') }}
        </Link>
    </template>
</AuthLayout>
</template>
