<script setup>
    defineProps({
        customClass: {
            type: String,
            default: 'w-16 h-16 mx-auto'
        }
    })
</script>

<template>
<img :class="customClass" src="/brand/izlevio-icon.svg?v=izlevio-3" alt="" aria-hidden="true" width="64" height="64"/>
</template>
