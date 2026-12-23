<script setup>
    import {computed, onUnmounted, ref} from "vue";
    import {Head, router, usePage} from "@inertiajs/vue3";
    import {Menu, X} from "@lucide/vue";
    import {
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
        TooltipProvider,
        VisuallyHidden,
    } from "reka-ui";
    import Button from "@Components/ui/Button.vue";
    import ThemeToggle from "@Components/ui/ThemeToggle.vue";
    import LanguageSwitcher from "@Components/Layout/LanguageSwitcher.vue";
    import Logo from "@Components/Logo.vue";
    import UserMenu from "@Components/Layout/UserMenu.vue";
    import Toaster from "@Components/ui/Toaster.vue";
    import UploadTray from "@Components/Uploads/UploadTray.vue";
    import StudioRail from "@Components/Studio/StudioRail.vue";
    import {usePageEnter} from "@Composables/usePageEnter.js";

    // İlk açılışta ya da View Transitions olmayan tarayıcıda içerik belirerek gelir
    const pageEnter = usePageEnter()

    defineProps({
        headTitle: String,
        title: String,
        description: String,
    })

    const page = usePage()
    const channel = computed(() => page.props.auth.channel)
    const drawerOpen = ref(false)

    onUnmounted(router.on('navigate', () => drawerOpen.value = false))
</script>

<template>
<Head :title="headTitle ? `${headTitle} · ${$t('Stüdyo')}` : $t('Stüdyo')"/>

<TooltipProvider :delay-duration="300">
<div class="min-h-full bg-studio">
    <aside class="vt-app-sidebar fixed inset-y-0 left-0 z-30 hidden w-64 lg:block">
        <StudioRail/>
    </aside>

    <div class="lg:pl-64">
        <header class="vt-app-header sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line bg-studio/80 px-4 backdrop-blur-md sm:px-6 lg:px-10">
            <Button variant="ghost" size="icon" class="lg:hidden" :aria-label="$t('Menüyü aç')" @click="drawerOpen = true">
                <Menu class="size-5"/>
            </Button>
            <div class="flex items-center gap-2 lg:hidden">
                <Logo custom-class="size-7"/>
                <span class="font-semibold">{{ $t('Stüdyo') }}</span>
            </div>
            <p class="hidden min-w-0 truncate text-sm lg:block">
                <span class="text-fg-subtle">{{ channel.name }}</span>
                <span class="mx-2 text-fg-subtle">/</span>
                <span class="font-medium">{{ headTitle }}</span>
            </p>
            <div class="ml-auto flex items-center gap-1 sm:gap-2">
                <LanguageSwitcher/>
                <ThemeToggle/>
                <UserMenu/>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-10" :class="pageEnter && 'animate-page-in'">
            <div v-if="title || $slots.actions" class="mb-8 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ title }}</h1>
                    <p v-if="description" class="mt-1.5 text-sm text-fg-muted">{{ description }}</p>
                </div>
                <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
                    <slot name="actions"/>
                </div>
            </div>

            <slot/>
        </main>
    </div>

    <DialogRoot v-model:open="drawerOpen">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
            <DialogContent class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] shadow-2xl data-[state=open]:animate-slide-in-left data-[state=closed]:animate-slide-out-left">
                <VisuallyHidden>
                    <DialogTitle>{{ $t('Stüdyo menüsü') }}</DialogTitle>
                    <DialogDescription>{{ $t('Stüdyo sayfaları arasında gezinin') }}</DialogDescription>
                </VisuallyHidden>
                <StudioRail/>
                <DialogClose class="absolute top-4 right-3 rounded-full p-2 text-rail-muted hover:bg-rail-hover hover:text-rail-fg" :aria-label="$t('Menüyü kapat')">
                    <X class="size-5"/>
                </DialogClose>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>

    <Toaster/>
    <UploadTray/>
</div>
</TooltipProvider>
</template>
