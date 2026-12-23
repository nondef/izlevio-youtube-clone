<script setup>
    import {computed} from "vue";
    import {Monitor, Moon, Sun} from "@lucide/vue";
    import {TooltipContent, TooltipPortal, TooltipRoot, TooltipTrigger} from "reka-ui";
    import {useTheme} from "@Composables/useTheme.js";
    import Button from "./Button.vue";
    import {t} from "@Utils/i18n.js";

    const {mode, cycle} = useTheme()

    const current = computed(() => ({
        auto: {icon: Monitor, label: t('Tema: sistem')},
        light: {icon: Sun, label: t('Tema: açık')},
        dark: {icon: Moon, label: t('Tema: koyu')},
    })[mode.value] ?? {icon: Monitor, label: t('Tema: sistem')})
</script>

<template>
<TooltipRoot>
    <TooltipTrigger as-child>
        <Button variant="ghost" size="icon" @click="cycle" :aria-label="current.label">
            <component :is="current.icon" class="size-5"/>
        </Button>
    </TooltipTrigger>
    <TooltipPortal>
        <TooltipContent :side-offset="6"
                        class="z-50 rounded-md bg-fg px-2 py-1 text-xs font-medium text-canvas shadow-md">
            {{ current.label }}
        </TooltipContent>
    </TooltipPortal>
</TooltipRoot>
</template>
