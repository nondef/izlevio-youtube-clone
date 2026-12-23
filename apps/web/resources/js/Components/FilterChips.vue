<script setup>
    import {nextTick, onMounted, ref, watch} from "vue";
    import {useResizeObserver, useScroll} from "@vueuse/core";
    import {ChevronLeft, ChevronRight} from "@lucide/vue";
    import Avatar from "./ui/Avatar.vue";

    // Yatay kaydırılan seçim şeridi; masaüstünde kenarlarda kaydırma okları
    const props = defineProps({
        // [{value, label, image?}]
        options: Array,
        label: String,
    })

    const model = defineModel()

    const track = ref(null)
    const {x, arrivedState} = useScroll(track, {behavior: 'smooth'})

    // Seçili çipin vurgusu bir sonrakine kayar: çip arka planlarının üstünde, yazıların altında
    const indicator = ref(null)

    const moveIndicator = () => {
        const chip = track.value?.querySelector('[aria-selected="true"]')

        indicator.value = chip ? {
            left: `${chip.offsetLeft}px`,
            top: `${chip.offsetTop}px`,
            width: `${chip.offsetWidth}px`,
            height: `${chip.offsetHeight}px`,
        } : null
    }

    // İlk konum mount anında; sonra seçim, seçenekler ya da genişlik değişince
    onMounted(moveIndicator)
    watch(() => [model.value, props.options.length], () => nextTick(moveIndicator))
    useResizeObserver(track, moveIndicator)
</script>

<template>
<div class="relative">
    <div ref="track" class="relative flex gap-2 overflow-x-auto py-3 [scrollbar-width:none]" role="tablist" :aria-label="label">
        <span v-if="indicator" aria-hidden="true" :style="indicator"
              class="pointer-events-none absolute z-[1] rounded-lg bg-fg transition-all duration-300 ease-out"></span>

        <button v-for="option in options" :key="option.value" type="button" role="tab"
                :aria-selected="model === option.value"
                class="flex h-8 shrink-0 items-center rounded-lg px-3 text-sm font-medium whitespace-nowrap transition-colors"
                :class="model === option.value ? 'text-canvas' : 'bg-muted text-fg hover:bg-muted-strong'"
                @click="model = option.value">
            <!-- Yazı vurgunun üstünde kalır -->
            <span class="relative z-[2] flex items-center gap-2">
                <Avatar v-if="option.image" :src="option.image" :name="option.label" size="xs" class="-ml-1"/>
                {{ option.label }}
            </span>
        </button>
    </div>

    <!-- Kenar okları: kaydırılacak içerik varsa görünür -->
    <div v-if="!arrivedState.left" class="pointer-events-none absolute inset-y-0 left-0 z-[3] hidden items-center bg-linear-to-r from-canvas via-canvas to-transparent pr-8 md:flex">
        <button type="button" class="pointer-events-auto flex size-8 items-center justify-center rounded-full hover:bg-muted"
                :aria-label="$t('Geri kaydır')" @click="x -= 300">
            <ChevronLeft class="size-5"/>
        </button>
    </div>
    <div v-if="!arrivedState.right" class="pointer-events-none absolute inset-y-0 right-0 z-[3] hidden items-center justify-end bg-linear-to-l from-canvas via-canvas to-transparent pl-8 md:flex">
        <button type="button" class="pointer-events-auto flex size-8 items-center justify-center rounded-full hover:bg-muted"
                :aria-label="$t('İleri kaydır')" @click="x += 300">
            <ChevronRight class="size-5"/>
        </button>
    </div>
</div>
</template>
