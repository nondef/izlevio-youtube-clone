<script setup>
    import {useId} from "vue";

    defineOptions({inheritAttrs: false})

    const model = defineModel()

    defineProps({
        label: String,
        hint: String,
        error: String,
        multiline: Boolean,
        rows: {
            type: Number,
            default: 5,
        },
        maxlength: Number,
        // Kullanıcı adı gibi alanlar için önek, ör. "@"
        prefix: String,
    })

    const id = useId()
</script>

<template>
<div>
    <div class="mb-1.5 flex items-baseline justify-between gap-3">
        <label :for="id" class="text-sm font-medium">{{ label }}</label>
        <span v-if="maxlength" class="text-xs text-fg-subtle tabular-nums">{{ (model ?? '').length }}/{{ maxlength }}</span>
    </div>

    <textarea v-if="multiline" :id="id" v-model="model" :rows="rows" :maxlength="maxlength"
              :aria-invalid="!!error || undefined" v-bind="$attrs"
              class="block w-full resize-y rounded-xl border border-line bg-canvas transition-[border-color,box-shadow] px-3.5 py-2.5 text-sm text-fg placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15 aria-invalid:border-red-500"></textarea>

    <div v-else class="flex rounded-xl border border-line bg-canvas transition-[border-color,box-shadow] focus-within:border-accent focus-within:ring-3 focus-within:ring-accent/15"
         :class="error && 'border-red-500'">
        <span v-if="prefix" class="flex items-center pl-3.5 text-sm text-fg-subtle">{{ prefix }}</span>
        <input :id="id" v-model="model" :maxlength="maxlength" :aria-invalid="!!error || undefined" v-bind="$attrs"
               :class="prefix ? 'pl-1' : 'pl-3.5'"
               class="h-11 w-full min-w-0 rounded-xl border-0 bg-transparent pr-3.5 text-sm text-fg placeholder:text-fg-subtle focus:ring-0">
    </div>

    <!-- Hata ve ipucu yerini yumuşakça değiştirir (app.css .reveal) -->
    <Transition name="reveal" mode="out-in">
        <p v-if="error" key="error" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
        <p v-else-if="hint" key="hint" class="mt-1.5 text-xs text-fg-muted">{{ hint }}</p>
    </Transition>
</div>
</template>
