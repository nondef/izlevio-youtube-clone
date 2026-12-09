<script setup>
    defineOptions({inheritAttrs: false})

    const model = defineModel()

    defineProps({
        label: String,
        error: String,
        id: {
            type: String,
            required: true,
        },
    })
</script>

<template>
<div :class="$attrs.class">
    <label v-if="label" :for="id" class="mb-1.5 block text-sm font-medium">{{ label }}</label>
    <input v-model="model" :id="id" v-bind="{...$attrs, class: undefined}"
           :aria-invalid="!!error || undefined"
           :aria-describedby="error ? `${id}-error` : undefined"
           class="block h-11 w-full rounded-xl border border-line bg-surface shadow-card px-3.5 text-sm text-fg placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15 aria-invalid:border-red-500">
    <Transition name="reveal">
        <p v-if="error" :id="`${id}-error`" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
    </Transition>
</div>
</template>
