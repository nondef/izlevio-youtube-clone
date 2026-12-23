<script setup>
    import {Globe, Lock} from "@lucide/vue";
    import {RadioGroupItem, RadioGroupRoot} from "reka-ui";
    import {t} from "@Utils/i18n.js";

    const model = defineModel({type: Boolean, default: false})

    const options = [
        {value: true, label: t('Herkese açık'), description: t('Herkes izleyebilir; ana sayfada ve aramada görünür.'), icon: Globe},
        {value: false, label: t('Gizli'), description: t('Yalnızca siz görebilirsiniz. Hazır olduğunda yayınlayın.'), icon: Lock},
    ]
</script>

<template>
<RadioGroupRoot v-model="model" class="grid gap-2" :aria-label="$t('Görünürlük')">
    <RadioGroupItem v-for="option in options" :key="String(option.value)" :value="option.value"
                    class="flex items-start gap-3 rounded-xl border border-line p-3.5 text-left transition hover:bg-muted/50 data-[state=checked]:border-accent data-[state=checked]:bg-accent-soft">
        <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-fg-muted">
            <component :is="option.icon" class="size-4"/>
        </span>
        <span class="min-w-0 flex-1">
            <span class="block text-sm font-medium">{{ option.label }}</span>
            <span class="mt-0.5 block text-xs text-fg-muted">{{ option.description }}</span>
        </span>
        <span class="mt-1 flex size-4 shrink-0 items-center justify-center rounded-full border-2 border-muted-strong"
              :class="model === option.value && '!border-accent'">
            <span v-if="model === option.value" class="size-2 rounded-full bg-accent"></span>
        </span>
    </RadioGroupItem>
</RadioGroupRoot>
</template>
