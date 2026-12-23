<script setup>
    import {nextTick, ref, watch} from "vue";
    import {Head, Link, usePage} from "@inertiajs/vue3";
    import {ArrowLeft, Ban, CheckCircle2, Clapperboard, MessageSquare, Play, Users} from "@lucide/vue";
    import Logo from "@Components/Logo.vue";
    import ThemeToggle from "@Components/ui/ThemeToggle.vue";
    import LanguageSwitcher from "@Components/Layout/LanguageSwitcher.vue";
    import {t} from "@Utils/i18n.js";
    import {TooltipProvider} from "reka-ui";
    import {usePageEnter} from "@Composables/usePageEnter.js";

    // İlk açılışta ya da View Transitions olmayan tarayıcıda içerik belirerek gelir
    const pageEnter = usePageEnter()

    defineProps({
        headTitle: String,
        title: String,
        description: String,
    })

    const page = usePage()

    // Doğrulama hatası gelince form sallanır (her yeni hatada yeniden)
    const shake = ref(false)
    watch(() => page.props.errors, async errors => {
        if (!Object.keys(errors ?? {}).length) return
        shake.value = false
        await nextTick()
        requestAnimationFrame(() => shake.value = true)
    })

    const perks = [
        {icon: Clapperboard, text: t('Videolarını yükle, kalite seçenekleriyle yayınla')},
        {icon: Users, text: t('Sevdiğin kanallara abone ol, hiçbir şeyi kaçırma')},
        {icon: MessageSquare, text: t('Yorum yap, tartış, topluluğun parçası ol')},
    ]

    // Vitrin kolajı için soyut "video" kartları
    const tiles = [
        'from-accent/80 to-orange-400/60 rotate-[-6deg]',
        'from-violet-500/70 to-fuchsia-400/50 rotate-[4deg] translate-y-6',
        'from-sky-500/70 to-emerald-400/50 rotate-[-3deg] -translate-y-2',
        'from-amber-400/70 to-accent/60 rotate-[5deg] translate-y-4',
    ]
</script>

<template>
<Head :title="headTitle ?? title"/>

<TooltipProvider :delay-duration="300">
<div class="flex min-h-dvh">
    <!-- Vitrin paneli: sayfalar arasında sabit kalır (app.css .vt-auth-showcase) -->
    <aside class="vt-auth-showcase relative hidden w-[46%] max-w-2xl flex-col justify-between overflow-hidden bg-rail p-12 text-rail-fg lg:flex">
        <div class="animate-float pointer-events-none absolute -top-40 -left-32 size-[28rem] rounded-full bg-accent/35 blur-[120px]" aria-hidden="true"></div>
        <div class="animate-float pointer-events-none absolute -right-24 bottom-0 size-80 rounded-full bg-violet-500/25 blur-[110px] [animation-delay:-7s]" aria-hidden="true"></div>

        <Link :href="route('home')" class="group/brand relative flex items-center gap-2.5 self-start">
            <Logo custom-class="size-9 transition-transform duration-300 group-hover/brand:-rotate-6 group-hover/brand:scale-110"/>
            <span class="text-lg font-bold tracking-tight">{{ page.props.appName }}</span>
        </Link>

        <div class="relative">
            <div class="mb-12 grid max-w-md grid-cols-2 gap-4" aria-hidden="true">
                <!-- Dış katman açılışta yerine gelir, iç katman sürekli süzülür (animasyonlar çakışmasın diye ayrı) -->
                <div v-for="(tile, index) in tiles" :key="index"
                     :class="pageEnter && 'auth-tile-in'" :style="{animationDelay: `${index * 90}ms`}">
                    <div :class="tile" :style="{animationDelay: `${index * -1.7}s`}"
                         class="auth-tile-drift group/tile relative aspect-video rounded-2xl bg-linear-to-br shadow-2xl ring-1 ring-white/10 backdrop-blur">
                        <span class="absolute inset-0 m-auto flex size-10 items-center justify-center rounded-full bg-white/90 text-black shadow-lg transition-transform duration-300 group-hover/tile:scale-110">
                            <Play class="ml-0.5 size-4 fill-current"/>
                        </span>
                        <!-- Video oynuyormuş gibi dolan ilerleme çubuğu -->
                        <span class="absolute inset-x-2 bottom-2 h-1.5 overflow-hidden rounded-full bg-white/30">
                            <span class="auth-tile-progress block h-full rounded-full bg-white/85"
                                  :style="{animationDelay: `${index * -1.3}s`}"></span>
                        </span>
                    </div>
                </div>
            </div>

            <h2 :class="pageEnter && 'animate-rise [animation-delay:250ms]'" class="text-4xl leading-tight font-extrabold tracking-tight text-balance">
                {{ $t('Hikâyeni anlat,') }}<br>{{ $t('dünya izlesin.') }}
            </h2>
            <ul class="mt-8 space-y-3">
                <li v-for="(perk, index) in perks" :key="perk.text"
                    :class="pageEnter && 'animate-rise'" :style="pageEnter ? {animationDelay: `${350 + index * 70}ms`} : null"
                    class="group/perk flex items-center gap-3 text-rail-muted transition-colors hover:text-rail-fg">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10 text-rail-fg transition-[background-color,scale] group-hover/perk:scale-110 group-hover/perk:bg-white/20">
                        <component :is="perk.icon" class="size-4"/>
                    </span>
                    {{ perk.text }}
                </li>
            </ul>
        </div>

        <p class="relative text-sm text-rail-muted">© {{ new Date().getFullYear() }} {{ page.props.appName }}</p>
    </aside>

    <!-- Form alanı -->
    <main class="flex flex-1 flex-col" :class="pageEnter && 'animate-page-in'">
        <header class="flex items-center justify-between gap-3 p-4 sm:p-6">
            <Link :href="route('home')" class="group/back inline-flex items-center gap-1.5 rounded-full px-3 py-2 text-sm font-medium text-fg-muted hover:bg-muted hover:text-fg">
                <ArrowLeft class="size-4 transition-transform group-hover/back:-translate-x-0.5"/> {{ $t('Ana sayfa') }}
            </Link>
            <div class="flex items-center gap-1">
                <LanguageSwitcher/>
                <ThemeToggle/>
            </div>
        </header>

        <div class="flex flex-1 items-center justify-center px-4 pb-16 sm:px-6">
            <div class="w-full max-w-sm">
                <Link :href="route('home')" class="animate-pop-in mb-8 flex items-center gap-2.5 lg:hidden">
                    <Logo custom-class="size-9"/>
                    <span class="text-lg font-bold tracking-tight">{{ page.props.appName }}</span>
                </Link>

                <h1 class="animate-rise text-3xl font-extrabold tracking-tight">{{ title }}</h1>
                <!-- Açıklama değişince (ör. iki adımlı doğrulamada kurtarma kodu) yumuşakça yer değiştirir -->
                <Transition name="count" mode="out-in">
                    <p v-if="description" :key="description" class="animate-rise mt-2 text-fg-muted [animation-delay:60ms]">{{ description }}</p>
                </Transition>

                <Transition name="reveal">
                    <p v-if="page.props.flash?.status" role="status"
                       class="mt-6 flex items-start gap-2.5 rounded-2xl bg-emerald-500/10 p-4 text-sm text-emerald-800 dark:text-emerald-300">
                        <CheckCircle2 class="animate-pop mt-0.5 size-4 shrink-0"/>
                        {{ page.props.flash.status }}
                    </p>
                </Transition>

                <!-- Ör. oturum açıkken hesap yasaklandı (LogoutBannedUsers) -->
                <Transition name="reveal">
                    <p v-if="page.props.flash?.error" role="alert"
                       class="mt-6 flex items-start gap-2.5 rounded-2xl bg-red-500/10 p-4 text-sm text-red-800 dark:text-red-300">
                        <Ban class="mt-0.5 size-4 shrink-0"/>
                        {{ page.props.flash.error }}
                    </p>
                </Transition>

                <!-- Form alanları sırayla gelir (app.css .auth-form) -->
                <div class="auth-form mt-8" :class="shake && 'animate-shake'" @animationend.self="shake = false">
                    <slot/>
                </div>

                <div v-if="$slots.footer" class="animate-rise mt-8 text-center text-sm text-fg-muted [animation-delay:420ms]">
                    <slot name="footer"/>
                </div>
            </div>
        </div>
    </main>
</div>
</TooltipProvider>
</template>
