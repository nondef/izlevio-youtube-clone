<script setup>
    import {
        AlertDialogCancel,
        AlertDialogContent,
        AlertDialogDescription,
        AlertDialogOverlay,
        AlertDialogPortal,
        AlertDialogRoot,
        AlertDialogTitle,
    } from "reka-ui";
    import Button from "./Button.vue";
    import {t} from "@Utils/i18n.js";

    const open = defineModel('open', {type: Boolean, default: false})

    defineProps({
        title: String,
        description: String,
        confirmLabel: {
            type: String,
            default: () => t('Sil'),
        },
        loading: Boolean,
    })

    const emit = defineEmits(['confirm'])
</script>

<template>
<AlertDialogRoot v-model:open="open">
    <AlertDialogPortal>
        <AlertDialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <AlertDialogContent class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <AlertDialogTitle class="text-lg font-semibold">{{ title }}</AlertDialogTitle>
            <AlertDialogDescription class="mt-2 text-sm text-fg-muted">
                <slot>{{ description }}</slot>
            </AlertDialogDescription>
            <div class="mt-6 flex justify-end gap-2">
                <AlertDialogCancel as-child>
                    <Button variant="ghost">{{ $t('Vazgeç') }}</Button>
                </AlertDialogCancel>
                <!-- Onay butonu diyaloğu kendisi kapatmaz; işlem bitince ebeveyn kapatır -->
                <Button variant="danger" :loading="loading" @click="emit('confirm')">{{ confirmLabel }}</Button>
            </div>
        </AlertDialogContent>
    </AlertDialogPortal>
</AlertDialogRoot>
</template>
