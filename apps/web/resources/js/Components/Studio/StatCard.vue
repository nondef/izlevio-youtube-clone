<script setup>
    import {TrendingDown, TrendingUp} from "@lucide/vue";
    import {useCountUp} from "@Composables/useCountUp.js";
    import {intlLocale} from "@Utils/i18n.js";

    const props = defineProps({
        label: String,
        value: [String, Number],
        // Ör. "+12 son 28 günde"
        hint: String,
        icon: [Object, Function],
        // Önceki eş döneme göre yüzde değişim; null: karşılaştırılamaz (önceki dönem 0)
        change: Number,
    })

    const percent = new Intl.NumberFormat(intlLocale, {maximumFractionDigits: 1})

    // Sayı açılışta 0'dan, dönem değişince önceki değerden sayarak gelir
    const displayed = useCountUp(() => props.value)
</script>

<template>
<div class="min-w-0 rounded-2xl border border-line bg-surface p-4 shadow-card transition-[border-color,box-shadow] hover:border-muted-strong sm:p-5">
    <div class="flex items-center justify-between gap-3">
        <p class="min-w-0 text-[13px] leading-snug font-medium text-fg-muted sm:text-sm">{{ label }}</p>
        <span v-if="icon" class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-fg-muted max-sm:hidden">
            <component :is="icon" class="size-4"/>
        </span>
    </div>
    <p class="mt-2 truncate text-2xl font-semibold tracking-tight tabular-nums sm:mt-3 sm:text-3xl">
        <!-- Ekran okuyucu ara değerleri değil son değeri okur -->
        <span aria-hidden="true">{{ displayed }}</span>
        <span class="sr-only">{{ value }}</span>
    </p>
    <p v-if="hint" class="mt-1 text-xs text-fg-muted">{{ hint }}</p>
    <!-- Renk tek başına anlam taşımaz: ok ikonu ve "önceki döneme göre" yazısı da var -->
    <p v-if="change !== null && change !== undefined" class="mt-2 flex flex-wrap items-center gap-1 text-xs">
        <span class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 font-semibold tabular-nums"
              :class="change > 0 ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-400' : change < 0 ? 'bg-red-500/12 text-red-700 dark:text-red-400' : 'bg-muted text-fg-muted'">
            <TrendingUp v-if="change > 0" class="size-3.5"/>
            <TrendingDown v-else-if="change < 0" class="size-3.5"/>
            %{{ percent.format(Math.abs(change)) }}
        </span>
        <span class="text-fg-muted">{{ $t('önceki döneme göre') }}</span>
    </p>
</div>
</template>
