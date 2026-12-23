<script setup>
import { onUnmounted, ref, watch } from "vue";
import { Head, router, usePage } from "@inertiajs/vue3";
import { useMediaQuery, useStorage } from "@vueuse/core";
import { Menu, Upload, X } from "@lucide/vue";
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
import Search from "@Components/Search.vue";
import Brand from "@Components/ui/Brand.vue";
import Button from "@Components/ui/Button.vue";
import ThemeToggle from "@Components/ui/ThemeToggle.vue";
import SidebarNav from "@Components/Layout/SidebarNav.vue";
import UserMenu from "@Components/Layout/UserMenu.vue";
import AuthPrompt from "@Components/AuthPrompt.vue";
import Toaster from "@Components/ui/Toaster.vue";
import UploadIndicator from "@Components/Uploads/UploadIndicator.vue";
import NotificationBell from "@Components/Layout/NotificationBell.vue";
import MobileTabBar from "@Components/Layout/MobileTabBar.vue";
import LanguageSwitcher from "@Components/Layout/LanguageSwitcher.vue";
import { usePageEnter } from "@Composables/usePageEnter.js";

// İlk açılışta ya da View Transitions olmayan tarayıcıda içerik belirerek gelir
const pageEnter = usePageEnter()

const props = defineProps({
    headerText: String,
    showHeader: Boolean,
    headTitle: String,
    // Henüz yenilenmemiş sayfalar içeriği bir kart içinde bekliyor.
    card: {
        type: Boolean,
        default: true,
    },
    class: {
        type: String,
        default: 'px-5 py-6 sm:px-7',
    },
    // Video sayfasındaki gibi: yan menü gizli, menü butonu çekmeceyi açar
    hideSidebar: Boolean,
})

const page = usePage()

const isDesktop = useMediaQuery('(min-width: 1024px)')
const collapsed = useStorage('sidebar-collapsed', false)
const drawerOpen = ref(false)

const toggleSidebar = () => isDesktop.value && !props.hideSidebar
    ? collapsed.value = !collapsed.value
    : drawerOpen.value = true

// Sayfa değişince çekmece menüyü kapat
onUnmounted(router.on('navigate', () => drawerOpen.value = false))
watch(isDesktop, value => value && !props.hideSidebar && (drawerOpen.value = false))
</script>

<template>
    <Head>
        <title>{{ headTitle }}</title>
    </Head>

    <TooltipProvider :delay-duration="300">
        <div class="min-h-full">
            <!-- Üst bar -->
            <header
                class="vt-app-header sticky top-0 z-40 flex h-14 items-center gap-2 bg-canvas/85 px-2 backdrop-blur-md sm:gap-4 sm:px-4">
                <div class="flex shrink-0 items-center gap-1 sm:gap-3">
                    <Button variant="ghost" size="icon" :aria-label="$t('Menüyü aç/kapat')" @click="toggleSidebar">
                        <Menu class="size-5"/>
                    </Button>
                    <Brand/>
                </div>

                <div class="flex flex-1 justify-end md:justify-center">
                    <Search/>
                </div>

                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                    <Button v-if="page.props.auth.channel"
                            :href="route('channel-dashboard.video.upload.index', {channel: page.props.auth.channel.id})"
                            variant="secondary" size="sm" class="max-md:hidden">
                        <Upload class="size-4"/>
                        {{ $t('Yükle') }}
                    </Button>
                    <UploadIndicator/>
                    <LanguageSwitcher/>
                    <ThemeToggle/>
                    <NotificationBell v-if="page.props.auth.user"/>
                    <UserMenu v-if="page.props.auth.user"/>
                    <Button v-else :href="route('login')" variant="outline" size="sm">{{ $t('Giriş yap') }}</Button>
                </div>
            </header>

            <div class="flex">
                <!-- Masaüstü yan menü -->
                <aside v-if="!hideSidebar" :class="[collapsed ? 'w-[76px]' : 'w-60', 'vt-app-sidebar']"
                       class="sticky top-14 hidden h-[calc(100dvh-3.5rem)] shrink-0 overflow-y-auto scrollbar-thin lg:block">
                    <SidebarNav :collapsed="collapsed"/>
                </aside>

                <main class="min-w-0 flex-1 px-4 pt-2 pb-[calc(2.5rem+var(--tabbar-h))] sm:px-6 lg:pr-8 lg:pl-4">
                    <h1 v-if="showHeader" class="mb-6 text-2xl font-bold tracking-tight sm:text-3xl">{{ headerText }}</h1>

                    <div
                        :class="[card && 'rounded-2xl border border-line bg-surface', pageEnter && 'animate-page-in', props.class]">
                        <slot/>
                    </div>
                </main>
            </div>

            <MobileTabBar/>
            <AuthPrompt/>
            <Toaster/>

            <!-- Çekmece menü (mobil ya da hideSidebar) -->
            <DialogRoot v-model:open="drawerOpen">
                <DialogPortal>
                    <DialogOverlay
                        class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
                    <DialogContent
                        class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] overflow-y-auto bg-surface shadow-2xl data-[state=open]:animate-slide-in-left data-[state=closed]:animate-slide-out-left">
                        <VisuallyHidden>
                            <DialogTitle>{{ $t('Menü') }}</DialogTitle>
                            <DialogDescription>{{ $t('Site içi gezinme') }}</DialogDescription>
                        </VisuallyHidden>
                        <div class="flex h-14 items-center gap-3 px-2">
                            <DialogClose as-child>
                                <Button variant="ghost" size="icon" :aria-label="$t('Menüyü kapat')">
                                    <X class="size-5"/>
                                </Button>
                            </DialogClose>
                            <Brand/>
                        </div>
                        <SidebarNav/>
                    </DialogContent>
                </DialogPortal>
            </DialogRoot>
        </div>
    </TooltipProvider>
</template>
