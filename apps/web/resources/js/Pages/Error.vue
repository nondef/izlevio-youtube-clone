<script setup>
    import {computed, onMounted, onUnmounted, ref, watch} from "vue";
    import {Head, Link, router, usePage} from "@inertiajs/vue3";
    import {
        ArrowLeft, Ban, Gauge, Hourglass, Home, LogIn, RotateCw, Search, SearchX, ServerCrash, ShieldAlert, Wrench,
    } from "@lucide/vue";
    import {TooltipProvider} from "reka-ui";
    import Logo from "@Components/Logo.vue";
    import Button from "@Components/ui/Button.vue";
    import ThemeToggle from "@Components/ui/ThemeToggle.vue";
    import {prefersReducedMotion} from "@Utils/viewTransition.js";

    /*
     * Tüm hata durumları için tek sayfa (bkz. bootstrap/app.php, App\Support\ErrorPage).
     * Uygulama düzeni (AppLayout) kullanılmaz: hata, oturum ve paylaşılan veriler
     * hazırlanmadan önce (ör. var olmayan adres) de oluşabilir.
     */
    const props = defineProps({
        status: {type: Number, required: true},
        title: String,
        description: String,
        retryAfter: Number,
        appName: String,
    })

    const page = usePage()
    const signedIn = computed(() => !!page.props.auth?.user)

    const icons = {403: ShieldAlert, 404: SearchX, 405: Ban, 419: Hourglass, 429: Gauge, 503: Wrench}
    const icon = computed(() => icons[props.status] ?? (props.status >= 500 ? ServerCrash : Ban))

    // Her durumun ikonu kendine göre hareket eder (app.css .error-icon-*)
    const iconMotions = {403: 'error-icon-pulse', 404: 'error-icon-scan', 405: 'error-icon-pulse', 419: 'error-icon-flip', 429: 'error-icon-wiggle', 503: 'error-icon-wiggle'}
    const iconMotion = computed(() => iconMotions[props.status] ?? 'error-icon-shake')

    const digits = computed(() => String(props.status).split(''))

    // Sayfayı yeniden denemek anlamlı olan durumlar
    const retryable = computed(() => [419, 429].includes(props.status) || props.status >= 500)

    // Televizyona tıklayınca "kanal değişir": renk çubukları ve yoğun parazit kısa bir an görünür
    const channel = ref(0)
    const switching = ref(false)
    let switchTimer = null

    const changeChannel = () => {
        channel.value++
        switching.value = true
        clearTimeout(switchTimer)
        switchTimer = setTimeout(() => switching.value = false, 450)
    }

    // Fareye doğru hafif eğilme (dokunmatik ekranda ve "hareketi azalt" açıkken yok)
    const tilt = ref({x: 0, y: 0})
    let frame = null

    const onPointerMove = event => {
        if (event.pointerType !== 'mouse') return
        cancelAnimationFrame(frame)
        frame = requestAnimationFrame(() => tilt.value = {
            x: (event.clientX / window.innerWidth) * 2 - 1,
            y: (event.clientY / window.innerHeight) * 2 - 1,
        })
    }

    const tvStyle = computed(() => ({transform: `perspective(800px) rotateX(${-tilt.value.y * 6}deg) rotateY(${tilt.value.x * 8}deg)`}))
    const blobStyle = computed(() => ({transform: `translate(${tilt.value.x * -24}px, ${tilt.value.y * -24}px)`}))

    // 429 / 503: Retry-After süresi dolana kadar geri sayım
    const remaining = ref(props.retryAfter ?? 0)
    let timer = null

    // Geri sayım halkası: her saniye bir parça boşalır
    const RING = 2 * Math.PI * 10
    const ringOffset = computed(() => RING * (1 - remaining.value / (props.retryAfter || 1)))

    // Süre dolunca "Tekrar dene" düğmesi dikkat çeker
    const ready = ref(false)
    watch(remaining, value => ready.value = value === 0 && props.retryAfter > 0)

    onMounted(() => {
        if (remaining.value > 0) {
            timer = setInterval(() => {
                remaining.value = Math.max(0, remaining.value - 1)
                if (!remaining.value) clearInterval(timer)
            }, 1000)
        }

        if (!prefersReducedMotion()) {
            window.addEventListener('pointermove', onPointerMove, {passive: true})
        }
    })

    onUnmounted(() => {
        clearInterval(timer)
        clearTimeout(switchTimer)
        cancelAnimationFrame(frame)
        window.removeEventListener('pointermove', onPointerMove)
    })

    const reload = () => window.location.reload()

    const canGoBack = ref(false)
    onMounted(() => canGoBack.value = window.history.length > 1)
    const goBack = () => window.history.back()

    // 404: aradığını bulamayan için doğrudan arama
    const query = ref('')
    const search = () => query.value.trim() && router.get(route('search.results'), {q: query.value.trim()})
</script>

<template>
<Head :title="`${title} · ${appName}`"/>

<TooltipProvider :delay-duration="300">
<div class="relative isolate flex min-h-dvh flex-col overflow-hidden bg-canvas text-fg">
    <!-- Arkada süzülen renk lekeleri; fareyle ters yöne hafifçe kayar -->
    <div aria-hidden="true" :style="blobStyle" class="pointer-events-none absolute inset-0 -z-10 transition-transform duration-700 ease-out">
        <div class="animate-float absolute -top-32 -left-24 size-[28rem] rounded-full bg-accent/15 blur-3xl"></div>
        <div class="animate-float absolute top-1/3 -right-32 size-[26rem] rounded-full bg-violet-500/10 blur-3xl [animation-delay:-5s]"></div>
        <div class="animate-float absolute -bottom-40 left-1/4 size-[22rem] rounded-full bg-sky-500/10 blur-3xl [animation-delay:-9s]"></div>
    </div>

    <header class="animate-fade-in flex items-center justify-between px-4 py-3 sm:px-6">
        <Link :href="route('home')" class="group/brand flex items-center gap-2 rounded-full pr-2 font-semibold tracking-tight">
            <Logo custom-class="size-8 transition-transform duration-300 group-hover/brand:-rotate-6 group-hover/brand:scale-110"/>
            {{ appName }}
        </Link>
        <ThemeToggle/>
    </header>

    <main class="flex flex-1 flex-col items-center justify-center px-4 pb-16 text-center">
        <div class="animate-pop-in relative mb-10 w-64 sm:w-80">
            <!-- Parazitli televizyon: tıklayınca kanal değişir, fareye doğru hafifçe eğilir -->
            <button type="button" @click="changeChannel" :aria-label="$t('Kanalı değiştir')"
                    class="tv-hover block w-full cursor-pointer rounded-[1.75rem] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent">
                <div :style="tvStyle" class="relative transition-transform duration-300 ease-out">
                    <!-- Antenler -->
                    <div class="absolute -top-10 left-1/2 flex -translate-x-1/2 gap-10">
                        <span class="tv-antenna relative block h-12 w-1 -rotate-[30deg] rounded-full bg-fg-subtle/60">
                            <span class="absolute -top-1.5 left-1/2 size-3 -translate-x-1/2 rounded-full bg-accent"></span>
                        </span>
                        <span class="tv-antenna relative block h-12 w-1 rotate-[30deg] rounded-full bg-fg-subtle/60 [animation-delay:-1.5s]">
                            <span class="absolute -top-1.5 left-1/2 size-3 -translate-x-1/2 rounded-full bg-fg-subtle"></span>
                        </span>
                    </div>

                    <div class="relative rounded-[1.75rem] border border-line bg-surface shadow-card p-3 shadow-2xl shadow-black/10">
                        <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-zinc-950">
                            <!-- Görüntü tüp ekran gibi açılır: önce parlak bir çizgi, sonra tüm ekran -->
                            <div class="tv-power-on absolute inset-0 bg-zinc-900">
                                <div :class="switching ? 'opacity-70' : 'opacity-25'" class="tv-static absolute inset-0 transition-opacity duration-150"></div>
                                <div class="tv-scanline absolute inset-x-0 top-0 h-1/4 bg-gradient-to-b from-transparent via-white/10 to-transparent"></div>

                                <!-- Kanal değişirken renk çubukları -->
                                <div v-if="switching" :key="channel" class="tv-channel-flash absolute inset-0 grid grid-cols-7">
                                    <span class="bg-zinc-200"></span>
                                    <span class="bg-yellow-400"></span>
                                    <span class="bg-cyan-400"></span>
                                    <span class="bg-green-500"></span>
                                    <span class="bg-fuchsia-500"></span>
                                    <span class="bg-red-500"></span>
                                    <span class="bg-blue-600"></span>
                                </div>

                                <!-- Kenarlarda koyulaşan tüp ekran -->
                                <div class="absolute inset-0 shadow-[inset_0_0_60px_rgba(0,0,0,0.85)]"></div>

                                <div class="relative flex h-full flex-col items-center justify-center gap-2 text-white">
                                    <p class="tv-glitch flex font-mono text-6xl font-bold tracking-tight sm:text-7xl">
                                        <span v-for="(digit, index) in digits" :key="index"
                                              class="animate-rise inline-block" :style="{animationDelay: `${450 + index * 90}ms`}">
                                            {{ digit }}
                                        </span>
                                    </p>
                                    <span class="animate-rise [animation-delay:750ms]">
                                        <component :is="icon" :class="iconMotion" class="size-6 text-white/70"/>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Ön panel: yanıp sönen güç ışığı, her tıklamada dönen kanal düğmesi -->
                        <div class="mt-3 flex items-center justify-between px-2">
                            <div class="flex gap-1.5">
                                <span class="size-2 animate-pulse rounded-full bg-accent"></span>
                                <span class="size-2 rounded-full bg-muted-strong"></span>
                            </div>
                            <div class="flex gap-2">
                                <span :style="{rotate: `${channel * 60}deg`}"
                                      class="relative size-4 rounded-full border-2 border-muted-strong transition-[rotate] duration-300">
                                    <span class="absolute top-0 left-1/2 h-1.5 w-0.5 -translate-x-1/2 rounded-full bg-muted-strong"></span>
                                </span>
                                <span class="size-4 rounded-full border-2 border-muted-strong"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Ayaklar -->
                    <div class="flex justify-between px-12">
                        <span class="h-3 w-2 rounded-b bg-muted-strong"></span>
                        <span class="h-3 w-2 rounded-b bg-muted-strong"></span>
                    </div>
                </div>
            </button>

            <!-- Zemindeki gölge: televizyon yükseldikçe küçülür -->
            <div aria-hidden="true" class="tv-shadow mx-auto mt-3 h-3 w-3/4 rounded-[50%] bg-black/15 blur-md dark:bg-black/50"></div>
        </div>

        <h1 class="animate-rise text-2xl font-bold tracking-tight [animation-delay:250ms] sm:text-3xl">{{ title }}</h1>
        <p class="animate-rise mt-3 max-w-md text-fg-muted [animation-delay:320ms]">{{ description }}</p>

        <Transition name="reveal">
            <p v-if="remaining > 0" class="animate-rise mt-4 flex items-center gap-2.5 text-sm text-fg-subtle [animation-delay:380ms]" aria-live="polite">
                <!-- Geri sayım halkası -->
                <span class="relative flex size-7 items-center justify-center">
                    <svg viewBox="0 0 24 24" class="absolute inset-0 -rotate-90" aria-hidden="true">
                        <circle cx="12" cy="12" r="10" fill="none" stroke-width="2.5" class="stroke-muted-strong"/>
                        <circle cx="12" cy="12" r="10" fill="none" stroke-width="2.5" stroke-linecap="round"
                                :stroke-dasharray="RING" :stroke-dashoffset="ringOffset" class="countdown-ring stroke-accent"/>
                    </svg>
                    <Transition name="count" mode="out-in">
                        <span :key="remaining" class="text-[0.65rem] font-semibold tabular-nums text-fg">{{ remaining }}</span>
                    </Transition>
                </span>
                {{ $tc('saniye sonra tekrar deneyebilirsiniz.', remaining) }}
            </p>
        </Transition>

        <!-- 404: arama -->
        <form v-if="status === 404" @submit.prevent="search" role="search"
              class="group/search animate-rise mt-8 flex w-full max-w-md items-center gap-2 rounded-full border border-line bg-surface py-1 pr-1 pl-4 shadow-card transition-[box-shadow,border-color] focus-within:border-fg-subtle focus-within:shadow-md [animation-delay:400ms]">
            <Search class="size-4 shrink-0 text-fg-subtle transition-[scale,color] group-focus-within/search:scale-110 group-focus-within/search:text-accent"/>
            <input v-model="query" type="search" :placeholder="$t('Video, kanal ya da liste ara')" :aria-label="$t('Ara')"
                   class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm placeholder:text-fg-subtle focus:ring-0">
            <Button type="submit" size="sm" :disabled="!query.trim()">{{ $t('Ara') }}</Button>
        </form>

        <div class="animate-rise mt-8 flex flex-wrap items-center justify-center gap-2 [animation-delay:460ms]">
            <Button v-if="retryable" @click="reload" :disabled="remaining > 0"
                    :class="ready && 'animate-ring-pulse'" class="group">
                <RotateCw class="size-4 transition-transform duration-500 group-hover:rotate-180"/>
                {{ status === 419 ? $t('Sayfayı yenile') : $t('Tekrar dene') }}
            </Button>
            <Button v-if="status === 403 && !signedIn" :href="route('login')" class="group">
                <LogIn class="size-4 transition-transform group-hover:translate-x-0.5"/>
                {{ $t('Giriş yap') }}
            </Button>
            <Button :href="route('home')" :variant="retryable || (status === 403 && !signedIn) ? 'secondary' : 'primary'" class="group">
                <Home class="size-4 transition-transform group-hover:-translate-y-0.5"/>
                {{ $t('Ana sayfa') }}
            </Button>
            <Button v-if="canGoBack" variant="ghost" @click="goBack" class="group">
                <ArrowLeft class="size-4 transition-transform group-hover:-translate-x-0.5"/>
                {{ $t('Geri dön') }}
            </Button>
        </div>
    </main>
</div>
</TooltipProvider>
</template>
