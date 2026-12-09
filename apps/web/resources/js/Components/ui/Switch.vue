<script setup>
    import {SwitchRoot, SwitchThumb} from "reka-ui";

    const model = defineModel({type: Boolean, default: false})
</script>

<template>
<SwitchRoot v-model="model"
            class="relative h-6 w-11 shrink-0 rounded-full bg-muted-strong transition-colors data-[state=checked]:bg-accent disabled:opacity-50">
    <SwitchThumb class="block size-5 translate-x-0.5 rounded-full bg-white shadow transition-transform data-[state=checked]:translate-x-[22px]"/>
</SwitchRoot>
</template>
