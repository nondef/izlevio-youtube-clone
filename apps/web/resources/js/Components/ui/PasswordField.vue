<script setup>
    import {computed, ref, useId} from "vue";
    import {Eye, EyeOff} from "@lucide/vue";
    import {t} from "@Utils/i18n.js";

    defineOptions({inheritAttrs: false})

    const model = defineModel({type: String, default: ''})

    const props = defineProps({
        label: String,
        error: String,
        hint: String,
        // Kayıt / parola sıfırlama formlarında güç göstergesi
        meter: Boolean,
    })

    const id = useId()
    const visible = ref(false)

    // Basit bir tahmin: uzunluk ve karakter çeşitliliği
    const strength = computed(() => {
        const value = model.value
        if (!value) return null

        let score = 0
        if (value.length >= 8) score++
        if (value.length >= 12) score++
        if (/[a-zçğıöşü]/.test(value) && /[A-ZÇĞİÖŞÜ]/.test(value)) score++
        if (/\d/.test(value)) score++
        if (/[^\p{L}\d]/u.test(value)) score++

        if (value.length < 8) return {level: 1, label: t('Çok kısa'), color: 'bg-red-500'}

        return [
            {level: 1, label: t('Zayıf'), color: 'bg-red-500'},
            {level: 2, label: t('Orta'), color: 'bg-amber-500'},
            {level: 3, label: t('İyi'), color: 'bg-lime-500'},
            {level: 4, label: t('Güçlü'), color: 'bg-emerald-500'},
        ][Math.min(Math.max(score - 1, 0), 3)]
    })
</script>

<template>
<div :class="$attrs.class">
    <div class="mb-1.5 flex items-baseline justify-between gap-3">
        <label :for="id" class="text-sm font-medium">{{ label }}</label>
        <slot name="label-action"/>
    </div>

    <div :class="error ? 'border-red-500' : 'border-line focus-within:border-accent focus-within:ring-3 focus-within:ring-accent/15'"
         class="flex rounded-xl border bg-canvas transition-[border-color,box-shadow]">
        <input :id="id" v-model="model" :type="visible ? 'text' : 'password'" v-bind="{...$attrs, class: undefined}"
               :aria-invalid="!!error || undefined" :aria-describedby="error || hint ? `${id}-help` : undefined"
               class="h-11 w-full min-w-0 rounded-xl border-0 bg-transparent px-3.5 text-sm text-fg placeholder:text-fg-subtle focus:ring-0">
        <button type="button" @click="visible = !visible" :aria-pressed="visible"
                :aria-label="visible ? $t('Parolayı gizle') : $t('Parolayı göster')"
                class="flex shrink-0 items-center px-3 text-fg-subtle hover:text-fg">
            <Transition name="icon-swap" mode="out-in">
                <EyeOff v-if="visible" class="size-4"/>
                <Eye v-else class="size-4"/>
            </Transition>
        </button>
    </div>

    <!-- Güç göstergesi: dilimler soldan sırayla dolar, etiket değişince kayar -->
    <Transition name="reveal">
        <div v-if="meter && strength" class="mt-2 flex items-center gap-3" aria-live="polite">
            <div class="grid flex-1 grid-cols-4 gap-1" aria-hidden="true">
                <span v-for="n in 4" :key="n" class="h-1 overflow-hidden rounded-full bg-muted-strong">
                    <span :class="[strength.color, n <= strength.level ? 'scale-x-100' : 'scale-x-0']"
                          :style="{transitionDelay: `${(n - 1) * 40}ms`}"
                          class="block h-full origin-left transition-[scale,background-color] duration-300"></span>
                </span>
            </div>
            <span class="w-16 overflow-hidden text-right text-xs font-medium text-fg-muted">
                <Transition name="count" mode="out-in">
                    <span :key="strength.label" class="inline-block">{{ strength.label }}</span>
                </Transition>
            </span>
        </div>
    </Transition>

    <!-- Hata ve ipucu yerini yumuşakça değiştirir (app.css .reveal) -->
    <Transition name="reveal" mode="out-in">
        <p v-if="error" key="error" :id="`${id}-help`" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
        <p v-else-if="hint" key="hint" :id="`${id}-help`" class="mt-1.5 text-xs text-fg-muted">{{ hint }}</p>
    </Transition>
</div>
</template>
