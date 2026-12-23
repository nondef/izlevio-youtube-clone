<script setup>
    defineProps({
        // [{value, label}]
        options: Array,
    })

    const model = defineModel()
</script>

<template>
<div class="mb-4 flex gap-2" role="group" :aria-label="$t('Sıralama')">
    <button v-for="option in options" :key="option.value" type="button"
            :aria-pressed="model === option.value"
            class="h-8 rounded-lg px-3 text-sm font-medium transition-colors"
            :class="model === option.value ? 'bg-fg text-canvas' : 'bg-muted text-fg hover:bg-muted-strong'"
            @click="model = option.value">
        {{ option.label }}
    </button>
</div>
</template>
