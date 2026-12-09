<script setup>
import { computed } from "vue";
import { AvatarFallback, AvatarImage, AvatarRoot } from "reka-ui";

const props = defineProps({
    src: String,
    name: {
        type: String,
        default: '',
    },
    size: {
        type: String,
        default: 'md', // xs | sm | md | lg | xl
    },
})

const sizes = {
    xs: 'size-6 text-[10px]',
    sm: 'size-8 text-xs',
    md: 'size-9 text-sm',
    lg: 'size-12 text-base',
    'xl-fixed': 'size-20 text-2xl',
    xl: 'size-20 text-2xl sm:size-28 sm:text-3xl',
    '2xl': 'size-28 text-3xl sm:size-40 sm:text-5xl',
}

const initials = computed(() => props.name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map(word => word[0])
    .join('')
    .toLocaleUpperCase('tr'))
</script>

<template>
    <AvatarRoot :class="sizes[size]"
                class="inline-flex shrink-0 select-none items-center justify-center overflow-hidden rounded-full bg-muted-strong align-middle">
        <AvatarImage v-if="src" :src="src" :alt="name" class="size-full object-cover"/>
        <AvatarFallback class="font-semibold text-fg-muted" :delay-ms="src ? 300 : 0">
            {{ initials }}
        </AvatarFallback>
    </AvatarRoot>
</template>
