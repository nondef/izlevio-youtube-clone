<script setup>
    import {Link, usePage} from "@inertiajs/vue3";
    import Logo from "../Logo.vue";
</script>

<template>
<Link :href="route('home')" class="flex items-center gap-2 rounded-lg" :aria-label="`${usePage().props.appName} ana sayfa`">
    <Logo custom-class="size-8 shrink-0"/>
    <span class="hidden text-lg font-bold tracking-tight sm:block">{{ usePage().props.appName }}</span>
</Link>
</template>
