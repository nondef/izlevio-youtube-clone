<script setup>
    // Küçük resmin altındaki kırmızı çubuk: videonun ne kadarı izlendi (0–1)
    defineProps({
        progress: Number,
    })
</script>

<template>
<span v-if="progress > 0" class="absolute inset-x-0 bottom-0 h-1 bg-white/40" aria-hidden="true">
    <!-- Açılışta soldan dolar -->
    <span class="animate-progress block h-full origin-left bg-accent" :style="{width: `${Math.max(progress, 0.02) * 100}%`}"></span>
</span>
</template>
