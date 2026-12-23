<script setup>
    import {Check, Languages} from "@lucide/vue";
    import {router} from "@inertiajs/vue3";
    import {
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuPortal,
        DropdownMenuRoot,
        DropdownMenuTrigger,
    } from "reka-ui";
    import Button from "../ui/Button.vue";
    import {locale, t} from "@Utils/i18n.js";

    // Dil adları kendi dillerinde yazılır: yanlış dili seçen kişi de kendi dilini bulabilsin
    const languages = [
        {code: 'tr', label: 'Türkçe'},
        {code: 'en', label: 'English'},
    ]

    // Dil sunucuda kaydedilir (hesap ya da çerez); sayfa yeni dille baştan yüklenir
    const choose = code => {
        if (code === locale) return

        router.put(route('locale.update'), {locale: code}, {
            preserveScroll: true,
            onSuccess: () => window.location.reload(),
        })
    }

    const itemClass = 'flex cursor-pointer items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm outline-none data-highlighted:bg-muted'
</script>

<template>
<DropdownMenuRoot>
    <DropdownMenuTrigger as-child>
        <Button variant="ghost" size="icon" :aria-label="t('Dil')" :title="t('Dil')">
            <Languages class="size-5"/>
        </Button>
    </DropdownMenuTrigger>

    <DropdownMenuPortal>
        <DropdownMenuContent align="end" :side-offset="8"
                             class="z-50 w-44 rounded-2xl border border-line bg-surface-raised p-1.5 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <DropdownMenuItem v-for="language in languages" :key="language.code" :class="itemClass"
                              :lang="language.code" @select="choose(language.code)">
                {{ language.label }}
                <Check v-if="language.code === locale" class="size-4 text-fg-muted"/>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenuPortal>
</DropdownMenuRoot>
</template>
