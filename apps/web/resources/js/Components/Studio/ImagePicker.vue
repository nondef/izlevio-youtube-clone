<script setup>
    import {ref, useId} from "vue";
    import {ImagePlus} from "@lucide/vue";

    const file = defineModel({default: null})

    const props = defineProps({
        // Yeni dosya seçilmemişken gösterilecek mevcut resim
        current: String,
        label: String,
        hint: String,
        error: String,
        // Tailwind en-boy oranı sınıfı, ör. 'aspect-video'
        aspect: {
            type: String,
            default: 'aspect-video',
        },
        rounded: {
            type: String,
            default: 'rounded-xl',
        },
    })

    const id = useId()
    const preview = ref(null)
    const dragging = ref(false)

    const accept = selected => {
        if (!selected || !selected.type.startsWith('image/')) {
            return
        }

        file.value = selected
        if (preview.value) URL.revokeObjectURL(preview.value)
        preview.value = URL.createObjectURL(selected)
    }

    const onDrop = event => {
        dragging.value = false
        accept(event.dataTransfer.files[0])
    }

    const reset = () => {
        file.value = null
        preview.value = null
    }

    defineExpose({reset})
</script>

<template>
<div>
    <p v-if="label" class="mb-1.5 text-sm font-medium">{{ label }}</p>
    <label :for="id"
           @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="onDrop"
           :class="[aspect, rounded, dragging ? 'border-accent ring-2 ring-accent/30' : 'border-line hover:border-muted-strong', error && 'border-red-500']"
           class="group relative flex cursor-pointer items-center justify-center overflow-hidden border-2 border-dashed bg-muted/50 transition">
        <img v-if="preview || current" :src="preview || current" alt="" class="absolute inset-0 size-full object-cover">
        <span :class="preview || current ? 'bg-black/55 text-white opacity-0 group-hover:opacity-100 group-focus-within:opacity-100' : 'text-fg-muted'"
              class="relative flex flex-col items-center gap-1.5 rounded-xl px-4 py-3 text-center text-xs font-medium transition">
            <ImagePlus class="size-5"/>
            {{ preview || current ? $t('Değiştir') : $t('Resim seçin ya da sürükleyin') }}
        </span>
        <input :id="id" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only"
               @change="event => accept(event.target.files[0])">
    </label>
    <p v-if="error" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
    <p v-else-if="hint" class="mt-1.5 text-xs text-fg-muted">{{ hint }}</p>
</div>
</template>
