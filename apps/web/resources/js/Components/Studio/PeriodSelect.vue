<script setup>
    // Stüdyo istatistik dönemi: 7 / 28 / 90 / 365 gün
    defineProps({
        periods: {
            type: Array,
            default: () => [7, 28, 90, 365],
        },
    })

    const model = defineModel({type: Number})

    const label = days => days === 365 ? '1 yıl' : `${days} gün`
</script>

<template>
<div class="flex rounded-xl bg-muted p-1" role="radiogroup" aria-label="Dönem">
    <button v-for="days in periods" :key="days" type="button" role="radio"
            :aria-checked="model === days"
            :class="model === days ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'"
            class="h-8 rounded-lg px-3 text-xs font-semibold whitespace-nowrap transition sm:text-sm"
            @click="model = days">
        {{ label(days) }}
    </button>
</div>
</template>
