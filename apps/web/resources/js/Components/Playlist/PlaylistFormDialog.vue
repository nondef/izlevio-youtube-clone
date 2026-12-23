<script setup>
    import {ref, watch} from "vue";
    import {
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
    } from "reka-ui";
    import {Globe, Lock} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import Field from "@Components/ui/Field.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const open = defineModel('open', {type: Boolean, default: false})

    const props = defineProps({
        // Verilirse düzenleme, verilmezse yeni liste
        playlist: Object,
    })

    const emit = defineEmits(['saved'])

    const toast = useToast()

    const visibilities = [
        {value: false, label: t('Gizli'), description: t('Yalnızca siz'), icon: Lock},
        {value: true, label: t('Herkese açık'), description: t('Kanalınızda görünür'), icon: Globe},
    ]
    const form = ref({title: '', description: ''})
    const errors = ref({})
    const submitting = ref(false)

    watch(open, value => {
        if (value) {
            form.value = {
                title: props.playlist?.title ?? '',
                description: props.playlist?.description ?? '',
                is_public: props.playlist?.is_public ?? false,
            }
            errors.value = {}
        }
    })

    const submit = async () => {
        submitting.value = true
        errors.value = {}

        try {
            const {data} = props.playlist
                ? await axios.patch(route('playlist.update', {playlist: props.playlist.id}), form.value)
                : await axios.post(route('playlist.store'), form.value)

            open.value = false
            emit('saved', data)
        } catch (error) {
            error.response?.status === 422
                ? errors.value = error.response.data.errors
                : toast.error(error)
        } finally {
            submitting.value = false
        }
    }
</script>

<template>
<DialogRoot v-model:open="open">
    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <DialogTitle class="text-lg font-semibold">
                {{ playlist ? $t('Listeyi düzenle') : $t('Yeni oynatma listesi') }}
            </DialogTitle>
            <DialogDescription class="mt-1 text-sm text-fg-muted">
                {{ $t('Herkese açık listeler kanalınızın “Oynatma listeleri” sekmesinde görünür.') }}
            </DialogDescription>

            <form class="mt-5 space-y-4" @submit.prevent="submit">
                <Field v-model="form.title" :label="$t('Ad')" :maxlength="150" :error="errors.title?.[0]"
                       :placeholder="$t('Liste için bir ad girin')" required autofocus/>
                <Field v-model="form.description" :label="$t('Açıklama')" multiline :rows="3" :maxlength="5000"
                       :error="errors.description?.[0]" :placeholder="$t('İsteğe bağlı')"/>

                <fieldset>
                    <legend class="mb-1.5 text-sm font-medium">{{ $t('Görünürlük') }}</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label v-for="option in visibilities" :key="String(option.value)"
                               class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-sm transition-colors has-focus-visible:ring-2 has-focus-visible:ring-accent"
                               :class="form.is_public === option.value ? 'border-accent bg-accent-soft' : 'border-line hover:bg-muted'">
                            <input v-model="form.is_public" type="radio" name="visibility" :value="option.value" class="sr-only">
                            <component :is="option.icon" class="mt-0.5 size-4 shrink-0 text-fg-muted"/>
                            <span>
                                <span class="block font-semibold">{{ option.label }}</span>
                                <span class="block text-xs text-fg-muted">{{ option.description }}</span>
                            </span>
                        </label>
                    </div>
                </fieldset>

                <div class="flex justify-end gap-2 pt-2">
                    <DialogClose as-child>
                        <Button variant="ghost">{{ $t('Vazgeç') }}</Button>
                    </DialogClose>
                    <Button type="submit" :loading="submitting" :disabled="!form.title.trim()">
                        {{ playlist ? $t('Kaydet') : $t('Oluştur') }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
