<script setup>
    import {computed} from "vue";
    import {Link} from "@inertiajs/vue3";

    const props = defineProps({
        variant: {
            type: String,
            default: 'primary', // primary | secondary | ghost | outline | danger
        },
        size: {
            type: String,
            default: 'md', // sm | md | lg | icon | icon-sm
        },
        href: String,
        type: {
            type: String,
            default: 'button',
        },
        loading: Boolean,
        disabled: Boolean,
    })

    const variants = {
        primary: 'bg-accent text-accent-fg shadow-button hover:bg-accent-hover',
        secondary: 'bg-muted text-fg hover:bg-muted-strong',
        ghost: 'text-fg hover:bg-muted active:bg-muted-strong',
        outline: 'border border-line bg-surface text-fg shadow-card hover:border-muted-strong hover:bg-muted',
        danger: 'bg-red-600 text-white shadow-button hover:bg-red-700',
    }

    const sizes = {
        sm: 'h-8 px-3 text-sm gap-1.5',
        md: 'h-10 px-4 text-sm gap-2',
        lg: 'h-12 px-6 text-base gap-2',
        icon: 'size-10',
        'icon-sm': 'size-8',
    }

    const classes = computed(() => [
        'inline-flex shrink-0 items-center justify-center rounded-full font-medium whitespace-nowrap select-none',
        // Basınca hafifçe küçülür: dokunmatik ekranda da tıklamanın algılandığı hissedilir
        'transition-[color,background-color,border-color,box-shadow,scale] duration-150 active:scale-[0.97]',
        'disabled:pointer-events-none disabled:opacity-50 disabled:shadow-none',
        variants[props.variant],
        sizes[props.size],
    ])
</script>

<template>
<Link v-if="href" :href="href" :class="classes">
    <slot/>
</Link>
<button v-else :type="type" :class="classes" :disabled="disabled || loading" :aria-busy="loading || undefined">
    <svg v-if="loading" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/>
    </svg>
    <slot/>
</button>
</template>
