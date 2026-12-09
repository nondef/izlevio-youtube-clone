<script setup>
    import {reactive, watch} from "vue";
    import {router} from "@inertiajs/vue3";
    import Switch from "@Components/ui/Switch.vue";
    import {useToast} from "@Composables/useToast.js";

    const props = defineProps({
        // {comments, replies, likes, new_videos}: tür => açık mı
        preferences: Object,
    })

    const toast = useToast()

    const options = [
        {key: 'comments', label: 'Videolarıma yorum yapıldığında', description: 'Kanalınızdaki bir videoya yeni bir yorum yazıldığında.'},
        {key: 'replies', label: 'Yorumuma yanıt verildiğinde', description: 'Herhangi bir videodaki yorumunuza biri yanıt yazdığında.'},
        {key: 'likes', label: 'İçeriğim beğenildiğinde', description: 'Videolarınız ya da yorumlarınız beğenildiğinde.'},
        {key: 'new_videos', label: 'Abone olduğum kanallar video yayınladığında', description: 'Abone olduğunuz bir kanal yeni bir video yayınladığında.'},
    ]

    const state = reactive({...props.preferences})
    watch(() => props.preferences, value => Object.assign(state, value))

    const update = (key, value) => {
        state[key] = value

        router.put(route('settings.notifications.update'), {...state}, {
            preserveScroll: true,
            only: ['notificationPreferences'],
            onSuccess: () => toast.success(value ? 'Bildirim açıldı' : 'Bildirim kapatıldı'),
            onError: () => {
                state[key] = !value
                toast.error('Ayar kaydedilemedi.')
            },
        })
    }
</script>

<template>
<section class="rounded-3xl border border-line bg-surface shadow-card" aria-labelledby="bildirimler-title">
    <div class="p-6 sm:p-8">
        <h2 id="bildirimler-title" class="text-lg font-bold">Bildirimler</h2>
        <p class="mt-1 text-sm text-fg-muted">Zilde hangi olaylar için bildirim görmek istediğinizi seçin.</p>

        <div class="mt-6 divide-y divide-line">
            <div v-for="option in options" :key="option.key"
                 class="flex items-start justify-between gap-6 py-5 first:pt-0 last:pb-0">
                <div>
                    <p :id="`notification-${option.key}-label`" class="text-sm font-semibold">{{ option.label }}</p>
                    <p class="mt-1 text-sm text-fg-muted">{{ option.description }}</p>
                </div>
                <Switch :model-value="state[option.key]" :aria-labelledby="`notification-${option.key}-label`"
                        @update:model-value="value => update(option.key, value)"/>
            </div>
        </div>
    </div>
</section>
</template>
