<script setup>
    import {computed, ref} from "vue";
    import {useElementSize} from "@vueuse/core";
    import {intlLocale} from "@Utils/i18n.js";

    const props = defineProps({
        // [{date: 'YYYY-MM-DD', views: Number}]
        series: {
            type: Array,
            required: true,
        },
    })

    const container = ref(null)
    const {width} = useElementSize(container)
    const height = 240
    const pad = {top: 12, right: 12, bottom: 28, left: 44}

    const numberFormat = new Intl.NumberFormat(intlLocale)
    const shortDate = new Intl.DateTimeFormat(intlLocale, {day: 'numeric', month: 'short'})
    const longDate = new Intl.DateTimeFormat(intlLocale, {day: 'numeric', month: 'long', weekday: 'long'})
    const parse = date => new Date(`${date}T00:00:00`)

    // Y ekseni için "temiz" bir üst sınır ve 4 eşit aralık (0 / 5 / 10 / 15 / 20 gibi)
    const ticks = computed(() => {
        const max = Math.max(...props.series.map(point => point.views), 0)

        if (max === 0) {
            return [0, 1, 2, 3, 4]
        }

        const rawStep = max / 4
        const magnitude = 10 ** Math.floor(Math.log10(rawStep))
        // Görüntülenme tam sayıdır; adım 1'den küçük olmasın
        const step = Math.max(1, [1, 2, 2.5, 5, 10].map(n => n * magnitude).find(n => n >= rawStep))

        return [0, 1, 2, 3, 4].map(i => Math.round(i * step))
    })

    const plotWidth = computed(() => Math.max(width.value - pad.left - pad.right, 0))
    const plotHeight = height - pad.top - pad.bottom

    const x = index => pad.left + (props.series.length > 1 ? index / (props.series.length - 1) : 0.5) * plotWidth.value
    const y = value => pad.top + plotHeight - (value / ticks.value.at(-1)) * plotHeight

    const points = computed(() => props.series.map((point, index) => ({...point, x: x(index), y: y(point.views)})))
    const linePath = computed(() => points.value.map((point, i) => `${i ? 'L' : 'M'}${point.x},${point.y}`).join(' '))
    const areaPath = computed(() => points.value.length
        ? `${linePath.value} L${points.value.at(-1).x},${pad.top + plotHeight} L${points.value[0].x},${pad.top + plotHeight} Z`
        : '')

    // X ekseni: kalabalık olmasın diye 7 günde her gün, 28 günde haftada bir, daha uzunda ~6 etiket
    const labelStep = computed(() => {
        const length = props.series.length
        return length <= 14 ? 1 : length <= 31 ? 7 : Math.ceil(length / 6)
    })
    // Yeni veri gelince (dönem değişimi) grubun yeniden çizilmesi için
    const drawKey = computed(() => `${props.series.length}-${props.series[0]?.date}-${props.series.at(-1)?.date}`)

    const xLabels = computed(() => points.value.filter((_, index) => (props.series.length - 1 - index) % labelStep.value === 0))

    const hovered = ref(null)

    const onMove = event => {
        if (!points.value.length) return

        const rect = event.currentTarget.getBoundingClientRect()
        const mouseX = event.clientX - rect.left
        hovered.value = points.value.reduce((nearest, point) =>
            Math.abs(point.x - mouseX) < Math.abs(nearest.x - mouseX) ? point : nearest)
    }

    const tooltipLeft = computed(() => {
        if (!hovered.value) return 0
        // Tooltip sağ kenardan taşmasın
        return Math.min(Math.max(hovered.value.x, 80), width.value - 80)
    })
</script>

<template>
<div ref="container" class="relative" @mouseleave="hovered = null">
    <svg v-if="width > 0" :width="width" :height="height" class="block touch-none"
         role="img" :aria-label="$t('Günlük görüntülenme grafiği; ayrıntılar aşağıdaki tabloda')"
         @mousemove="onMove" @pointerdown="onMove">
        <!-- Izgara ve Y ekseni -->
        <g>
            <template v-for="tick in ticks" :key="tick">
                <line :x1="pad.left" :x2="width - pad.right" :y1="y(tick)" :y2="y(tick)"
                      class="stroke-line" stroke-width="1"/>
                <text :x="pad.left - 10" :y="y(tick)" text-anchor="end" dominant-baseline="middle"
                      class="fill-fg-subtle text-[11px] tabular-nums">{{ numberFormat.format(tick) }}</text>
            </template>
        </g>

        <!-- X ekseni etiketleri -->
        <text v-for="point in xLabels" :key="point.date" :x="point.x" :y="height - 8" text-anchor="middle"
              class="fill-fg-subtle text-[11px]">{{ shortDate.format(parse(point.date)) }}</text>

        <!-- Veri: dönem değişince çizgi yeniden çizilir (bkz. app.css .chart-line) -->
        <g :key="drawKey">
            <path :d="areaPath" class="chart-area fill-accent/10"/>
            <path :d="linePath" pathLength="1" fill="none" class="chart-line stroke-accent" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>

            <!-- Son değer işareti: çizgi bitince belirir; imleç varken gizli -->
            <circle v-if="points.length" :cx="points.at(-1).x" :cy="points.at(-1).y" r="4"
                    class="chart-dot fill-accent stroke-surface transition-opacity" :class="hovered && 'opacity-0'" stroke-width="2"/>
        </g>

        <!-- Crosshair -->
        <g v-if="hovered">
            <line :x1="hovered.x" :x2="hovered.x" :y1="pad.top" :y2="pad.top + plotHeight"
                  class="stroke-fg-subtle" stroke-width="1"/>
            <circle :cx="hovered.x" :cy="hovered.y" r="5" class="fill-accent stroke-surface" stroke-width="2"/>
        </g>
    </svg>

    <div v-if="hovered" :style="{left: `${tooltipLeft}px`}"
         class="pointer-events-none absolute top-0 -translate-x-1/2 rounded-lg border border-line bg-surface-raised px-3 py-2 text-xs shadow-pop">
        <p class="text-fg-muted">{{ longDate.format(parse(hovered.date)) }}</p>
        <p class="mt-0.5 flex items-center gap-1.5 font-semibold">
            <span class="size-2 rounded-full bg-accent" aria-hidden="true"></span>
            {{ $tc(':count görüntülenme', hovered.views, {count: numberFormat.format(hovered.views)}) }}
        </p>
    </div>

    <table class="sr-only">
        <caption>{{ $tc('Son :count günün günlük görüntülenmeleri', series.length) }}</caption>
        <thead><tr><th scope="col">{{ $t('Tarih') }}</th><th scope="col">{{ $t('Görüntülenme') }}</th></tr></thead>
        <tbody>
            <tr v-for="point in series" :key="point.date">
                <td>{{ longDate.format(parse(point.date)) }}</td>
                <td>{{ point.views }}</td>
            </tr>
        </tbody>
    </table>
</div>
</template>
