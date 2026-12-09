<script setup>
    import {computed, nextTick, onMounted, ref, watch} from "vue";
    import {useResizeObserver} from "@vueuse/core";

    // Bölümlü seçim (ör. Popüler / Yeni / A–Z): seçili seçeneğin arka planı bir sonrakine kayar
    const props = defineProps({
        // [{value, label, icon?}]
        options: Array,
        label: String,
        // md: kutu biçimli (Kanallar sıralaması), sm: hap biçimli ve alçak (Abonelikler görünümü)
        size: {
            type: String,
            default: 'md',
        },
    })

    const model = defineModel()

    const group = ref(null)
    const indicator = ref(null)

    const styles = computed(() => props.size === 'sm'
        ? {group: 'rounded-full', item: 'h-8 rounded-full px-3 font-medium sm:px-4', indicator: 'rounded-full'}
        : {group: 'rounded-2xl', item: 'h-10 rounded-xl px-4 font-semibold', indicator: 'rounded-xl'})

    const moveIndicator = () => {
        const option = group.value?.querySelector('[aria-checked="true"]')

        indicator.value = option ? {
            left: `${option.offsetLeft}px`,
            top: `${option.offsetTop}px`,
            width: `${option.offsetWidth}px`,
            height: `${option.offsetHeight}px`,
        } : null
    }

    onMounted(moveIndicator)
    watch(() => [model.value, props.options.length], () => nextTick(moveIndicator))
    useResizeObserver(group, moveIndicator)
</script>

<template>
<div ref="group" class="relative isolate flex bg-muted p-1" :class="styles.group" role="radiogroup" :aria-label="label">
    <span v-if="indicator" aria-hidden="true" :style="indicator" :class="styles.indicator"
          class="pointer-events-none absolute -z-10 bg-surface shadow-sm transition-all duration-300 ease-out"></span>

    <button v-for="option in options" :key="String(option.value)" type="button" role="radio"
            :aria-checked="model === option.value"
            :class="[styles.item, model === option.value ? 'text-fg' : 'text-fg-muted hover:text-fg']"
            class="flex flex-1 items-center justify-center gap-2 text-sm whitespace-nowrap transition-colors sm:flex-none"
            @click="model = option.value">
        <component :is="option.icon" v-if="option.icon" class="size-4"/>
        {{ option.label }}
    </button>
</div>
</template>
