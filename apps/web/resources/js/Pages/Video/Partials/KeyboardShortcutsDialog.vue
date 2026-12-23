<script setup>
    import {
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
    } from "reka-ui";
    import {X} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import {t} from "@Utils/i18n.js";

    const open = defineModel('open', {type: Boolean, default: false})

    // Oynatıcının (Plyr) kendi kısayolları ve video sayfasına eklenenler (t, Shift+N, ?)
    const groups = [
        {
            title: t('Oynatma'),
            shortcuts: [
                {keys: [t('Boşluk')], alt: ['k'], label: t('Oynat / duraklat')},
                {keys: ['←'], alt: ['→'], label: '10 saniye geri / ileri'},
                {keys: ['0'], alt: ['9'], range: true, label: t('Videonun başına / %90\'ına git')},
                {keys: ['Shift', 'N'], label: t('Sıradaki video')},
            ],
        },
        {
            title: t('Ses'),
            shortcuts: [
                {keys: ['↑'], alt: ['↓'], label: t('Sesi aç / kıs')},
                {keys: ['m'], label: t('Sesi kapat / aç')},
            ],
        },
        {
            title: t('Görünüm'),
            shortcuts: [
                {keys: ['f'], label: t('Tam ekran')},
                {keys: ['t'], label: t('Tiyatro modu')},
                {keys: ['?'], label: t('Bu pencere')},
            ],
        },
    ]
</script>

<template>
<DialogRoot v-model:open="open">
    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-1/2 left-1/2 z-50 max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <div class="flex items-start justify-between gap-3">
                <DialogTitle class="text-lg font-bold">{{ $t('Klavye kısayolları') }}</DialogTitle>
                <DialogClose as-child>
                    <Button variant="ghost" size="icon-sm" class="-mt-1 -mr-1" :aria-label="$t('Kapat')">
                        <X class="size-4"/>
                    </Button>
                </DialogClose>
            </div>
            <DialogDescription class="mt-1 text-sm text-fg-muted">{{ $t('Yazı yazarken (ör. yorum kutusunda) kısayollar çalışmaz.') }}</DialogDescription>

            <div class="mt-5 space-y-5">
                <section v-for="group in groups" :key="group.title">
                    <h3 class="mb-2 text-xs font-semibold tracking-wide text-fg-subtle uppercase">{{ group.title }}</h3>
                    <dl class="divide-y divide-line">
                        <div v-for="shortcut in group.shortcuts" :key="shortcut.label" class="flex items-center justify-between gap-4 py-2 text-sm">
                            <dt>{{ shortcut.label }}</dt>
                            <dd class="flex shrink-0 items-center gap-1">
                                <kbd v-for="key in shortcut.keys" :key="key"
                                     class="min-w-7 rounded-md border border-line bg-muted px-1.5 py-0.5 text-center font-sans text-xs font-semibold">{{ key }}</kbd>
                                <template v-if="shortcut.alt">
                                    <span class="text-xs text-fg-subtle">{{ shortcut.range ? '–' : '/' }}</span>
                                    <kbd v-for="key in shortcut.alt" :key="key"
                                         class="min-w-7 rounded-md border border-line bg-muted px-1.5 py-0.5 text-center font-sans text-xs font-semibold">{{ key }}</kbd>
                                </template>
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
