<script setup>
    import {ArrowRight, Clapperboard} from "@lucide/vue";
    import Button from "./ui/Button.vue";

    defineProps({
        title: String,
        description: String,
        // {text: String, href: String}
        link: Object,
        icon: {
            type: [Object, Function],
            default: () => Clapperboard,
        },
    })
</script>

<template>
<div class="flex flex-col items-center px-6 py-20 text-center sm:py-28">
    <!-- İkon hafifçe süzülür -->
    <div class="animate-bob flex size-16 items-center justify-center rounded-2xl bg-accent-soft text-accent">
        <component :is="icon" class="size-8"/>
    </div>
    <h2 class="mt-6 text-2xl font-bold tracking-tight sm:text-3xl">{{ title }}</h2>
    <p v-if="description" class="mt-3 max-w-md text-fg-muted">{{ description }}</p>
    <div class="mt-8">
        <slot name="link">
            <Button v-if="link?.href" :href="link.href" variant="secondary">
                {{ link.text }}
                <ArrowRight class="size-4"/>
            </Button>
        </slot>
    </div>
</div>
</template>
