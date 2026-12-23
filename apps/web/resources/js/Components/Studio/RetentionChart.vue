<script setup>
    import {computed, ref} from "vue";
    import {useElementSize} from "@vueuse/core";
    import {formatDuration} from "@Utils/format.js";

    // İzleyici eğrisi: videonun her noktasına ulaşan izleyici yüzdesi (ViewsChart ile aynı görsel dil)
    const props = defineProps({
        // [{percent: 0..100, share: 0..100}]
        curve: {
            type: Array,
            required: true,
        },
        // Saniye; ipucunda videodaki an gösterilir
        duration: Number,
    })

    const container = ref(null)
    const {width} = useElementSize(container)
    const height = 220
    const pad = {top: 12, right: 12, bottom: 28, left: 44}
    const yTicks = [0, 25, 50, 75, 100]

    const plotWidth = computed(() => Math.max(width.value - pad.left - pad.right, 0))
    const plotHeight = height - pad.top - pad.bottom

    const x = percent => pad.left + percent / 100 * plotWidth.value
    const y = share => pad.top + plotHeight - share / 100 * plotHeight

    const points = computed(() => props.curve.map(point => ({...point, x: x(point.percent), y: y(point.share)})))
    const linePath = computed(() => points.value.map((point, i) => `${i ? 'L' : 'M'}${point.x},${point.y}`).join(' '))
    const areaPath = computed(() => points.value.length
        ? `${linePath.value} L${points.value.at(-1).x},${pad.top + plotHeight} L${points.value[0].x},${pad.top + plotHeight} Z`
        : '')

    const at = percent => props.duration ? formatDuration(Math.round(props.duration * percent / 100)) : `%${percent}`
    const xLabels = computed(() => points.value.filter(point => point.percent % 25 === 0))

    const hovered = ref(null)

    const onMove = event => {
        const rect = event.currentTarget.getBoundingClientRect()
        const mouseX = event.clientX - rect.left
        hovered.value = points.value.reduce((nearest, point) =>
            Math.abs(point.x - mouseX) < Math.abs(nearest.x - mouseX) ? point : nearest)
    }

    const tooltipLeft = computed(() => hovered.value ? Math.min(Math.max(hovered.value.x, 80), width.value - 80) : 0)
</script>

<template>
<div ref="container" class="relative" @mouseleave="hovered = null">
    <svg v-if="width > 0" :width="width" :height="height" class="block touch-none"
         role="img" :aria-label="$t('İzleyici eğrisi; ayrıntılar aşağıdaki tabloda')"
         @mousemove="onMove" @pointerdown="onMove">
        <g>
            <template v-for="tick in yTicks" :key="tick">
                <line :x1="pad.left" :x2="width - pad.right" :y1="y(tick)" :y2="y(tick)" class="stroke-line" stroke-width="1"/>
                <text :x="pad.left - 10" :y="y(tick)" text-anchor="end" dominant-baseline="middle"
                      class="fill-fg-subtle text-[11px] tabular-nums">%{{ tick }}</text>
            </template>
        </g>

        <text v-for="point in xLabels" :key="point.percent" :x="point.x" :y="height - 8"
              :text-anchor="point.percent === 0 ? 'start' : point.percent === 100 ? 'end' : 'middle'"
              class="fill-fg-subtle text-[11px] tabular-nums">{{ at(point.percent) }}</text>

        <!-- Çizgi soldan sağa çizilir (bkz. app.css .chart-line) -->
        <g>
            <path :d="areaPath" class="chart-area fill-accent/10"/>
            <path :d="linePath" pathLength="1" fill="none" class="chart-line stroke-accent" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
        </g>

        <g v-if="hovered">
            <line :x1="hovered.x" :x2="hovered.x" :y1="pad.top" :y2="pad.top + plotHeight" class="stroke-fg-subtle" stroke-width="1"/>
            <circle :cx="hovered.x" :cy="hovered.y" r="5" class="fill-accent stroke-surface" stroke-width="2"/>
        </g>
    </svg>

    <div v-if="hovered" :style="{left: `${tooltipLeft}px`}"
         class="pointer-events-none absolute top-0 -translate-x-1/2 rounded-lg border border-line bg-surface-raised px-3 py-2 text-xs shadow-pop">
        <p class="text-fg-muted tabular-nums">{{ at(hovered.percent) }} · videonun %{{ hovered.percent }}'i</p>
        <p class="mt-0.5 flex items-center gap-1.5 font-semibold">
            <span class="size-2 rounded-full bg-accent" aria-hidden="true"></span>
            {{ $t('İzleyicilerin %:percent\'i buraya ulaştı', {percent: hovered.share}) }}
        </p>
    </div>

    <table class="sr-only">
        <caption>{{ $t('Videonun her noktasına ulaşan izleyici yüzdesi') }}</caption>
        <thead><tr><th scope="col">{{ $t('Videodaki an') }}</th><th scope="col">{{ $t('Ulaşan izleyici') }}</th></tr></thead>
        <tbody>
            <tr v-for="point in curve" :key="point.percent">
                <td>{{ at(point.percent) }} (%{{ point.percent }})</td>
                <td>%{{ point.share }}</td>
            </tr>
        </tbody>
    </table>
</div>
</template>
