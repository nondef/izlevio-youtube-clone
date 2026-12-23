<script>
    import {router as inertiaRouter} from "@inertiajs/vue3";
    import {t} from "@Utils/i18n.js";

    // Son görülen kanal: sekme değişiminde düzen yeniden kurulur, giriş animasyonu tekrar oynamasın.
    // Kanal sayfalarından çıkılınca sıfırlanır; aynı kanala dönüşte giriş yine canlanır.
    let lastChannelId = null

    inertiaRouter.on('navigate', event => {
        if (!event.detail.page.component.startsWith('Channel/')) {
            lastChannelId = null
        }
    })
</script>

<script setup>
    import {computed, nextTick, ref, watch} from "vue";
    import {Link, router, usePage} from "@inertiajs/vue3";
    import {useClipboard} from "@vueuse/core";
    import {BellRing, Clapperboard, Eye, LayoutDashboard, Palette, Search, Share2, Users, X} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import {useSubscription} from "@Composables/useSubscription.js";
    import {formatCompactNumber} from "@Utils/format.js";
    import {useToast} from "@Composables/useToast.js";

    const props = defineProps({
        channel: {
            type: Object,
            required: true,
        },
        headTitle: String,
    })

    const page = usePage()
    const toast = useToast()

    const {subscribed, owner, count, processing, toggleSubscription} = useSubscription(props.channel, page.props.auth.user)

    // Kanala girişte başlık canlanır; aynı kanalın sekmeleri arasında geçerken tekrar etmez
    const enter = lastChannelId !== props.channel.id
    lastChannelId = props.channel.id

    // Abone olunca zil sallanır (sayfa açılırken zaten aboneyse değil)
    const ring = ref(false)
    watch(subscribed, value => ring.value = value)

    const tabs = computed(() => [
        {label: t('Ana sayfa'), href: route('channel.home', {identifier: props.channel.identifier}), active: route().current('channel.home')},
        {label: t('Videolar'), href: route('channel.videos', {identifier: props.channel.identifier}), active: route().current('channel.videos')},
        {label: t('Oynatma listeleri'), href: route('channel.playlists', {identifier: props.channel.identifier}), active: route().current('channel.playlists')},
        {label: t('Hakkında'), href: route('channel.about', {identifier: props.channel.identifier}), active: route().current('channel.about')},
    ])

    // ---- Kanal içi arama: sonuçlar Videolar sekmesinde açılır ----
    const currentSearch = computed(() => route().current('channel.videos')
        ? new URL(page.url, window.location.origin).searchParams.get('q') ?? ''
        : '')
    const searchOpen = ref(!!currentSearch.value)
    const query = ref(currentSearch.value)
    const searchInput = ref(null)

    const openSearch = async () => {
        searchOpen.value = true
        await nextTick()
        searchInput.value?.focus()
    }

    const search = () => {
        const q = query.value.trim()
        if (!q) return

        router.get(route('channel.videos', {identifier: props.channel.identifier}), {q}, {preserveScroll: true})
    }

    const closeSearch = () => {
        searchOpen.value = false
        query.value = ''

        if (currentSearch.value) {
            router.get(route('channel.videos', {identifier: props.channel.identifier}), {}, {preserveScroll: true})
        }
    }

    const {copy} = useClipboard({legacy: true})
    const share = async () => {
        await copy(route('channel.home', {identifier: props.channel.identifier}))
        toast.success(t('Kanal bağlantısı kopyalandı'))
    }
</script>

<template>
<AppLayout :head-title="headTitle ?? channel.name" :card="false" class="">
    <!-- Hero -->
    <!-- Sekmeler arasında geçerken başlık sabit kalır (vt-channel-hero); girişte canlanır -->
    <section class="vt-channel-hero relative" :class="enter && 'channel-enter'">
        <div class="channel-cover relative h-36 overflow-hidden rounded-3xl sm:h-52 lg:h-72">
            <img v-if="channel.channel_cover_photo_url" :src="channel.channel_cover_photo_url" alt=""
                 class="channel-cover-image size-full object-cover">
            <!-- Kapak yoksa vurgu renginden bir degrade -->
            <div v-else class="size-full bg-[radial-gradient(ellipse_at_top_left,var(--accent),transparent_60%),radial-gradient(ellipse_at_bottom_right,var(--muted-strong),transparent_70%)] bg-muted"></div>
            <div class="absolute inset-0 bg-linear-to-t from-canvas via-canvas/20 to-transparent"></div>
        </div>

        <div class="relative -mt-14 flex flex-col gap-5 px-2 sm:-mt-20 sm:px-6 lg:flex-row lg:items-end lg:gap-8">
            <Avatar :src="channel.channel_photo_url" :name="channel.name" size="2xl"
                    class="channel-avatar shadow-2xl ring-4 ring-canvas"/>

            <div class="channel-info min-w-0 flex-1 lg:pb-2">
                <h1 class="text-3xl leading-tight font-extrabold tracking-tight break-words sm:text-5xl">{{ channel.name }}</h1>

                <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                    <span class="font-semibold">@{{ channel.identifier }}</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-fg-muted">
                        <Users class="size-3.5"/> {{ $tc(':count abone', count, {count: formatCompactNumber(count)}) }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-fg-muted">
                        <Clapperboard class="size-3.5"/> {{ $tc(':count video', channel.videos_count) }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-fg-muted">
                        <Eye class="size-3.5"/> {{ $tc(':count görüntülenme', channel.total_views, {count: formatCompactNumber(channel.total_views)}) }}
                    </span>
                </div>

                <Link v-if="channel.description" :href="route('channel.about', {identifier: channel.identifier})"
                      class="mt-3 line-clamp-1 max-w-2xl text-sm text-fg-muted hover:text-fg">
                    {{ channel.description }}
                </Link>
            </div>

            <div class="channel-actions flex shrink-0 flex-wrap items-center gap-2 lg:pb-2">
                <template v-if="owner">
                    <Button variant="secondary" :href="route('channel-dashboard.settings.index', {channel: channel.id})">
                        <Palette class="size-4"/> {{ $t('Kanalı özelleştir') }}
                    </Button>
                    <Button variant="secondary" :href="route('channel-dashboard.videos.index', {channel: channel.id})">
                        <LayoutDashboard class="size-4"/> {{ $t('Videoları yönet') }}
                    </Button>
                </template>
                <Button v-else size="lg" :variant="subscribed ? 'secondary' : 'primary'" :disabled="processing"
                        :aria-pressed="subscribed" @click="toggleSubscription">
                    <BellRing v-if="subscribed" class="size-4" :class="ring && 'animate-bell'" @animationend="ring = false"/>
                    {{ subscribed ? $t('Abone olundu') : $t('Abone ol') }}
                </Button>
                <Button variant="secondary" size="icon" :aria-label="$t('Kanalı paylaş')" @click="share">
                    <Share2 class="size-4"/>
                </Button>
            </div>
        </div>
    </section>

    <!-- Sekmeler -->
    <nav :aria-label="$t('Kanal bölümleri')"
         class="sticky top-14 z-30 -mx-4 mt-8 border-b border-line bg-canvas/85 px-4 backdrop-blur-md sm:-mx-6 sm:px-6 lg:mr-[-2rem] lg:-ml-4 lg:pr-8 lg:pl-4">
        <div class="flex items-center gap-1 py-2 sm:px-6">
            <div class="flex min-w-0 gap-1 overflow-x-auto [scrollbar-width:none]">
                <Link v-for="tab in tabs" :key="tab.label" :href="tab.href" preserve-scroll
                      :aria-current="tab.active && !currentSearch ? 'page' : undefined"
                      :class="tab.active && !currentSearch ? 'vt-channel-tab bg-fg text-canvas' : 'text-fg-muted hover:bg-muted hover:text-fg'"
                      class="inline-flex h-9 shrink-0 items-center rounded-full px-4 text-sm font-semibold transition-colors">
                    {{ tab.label }}
                </Link>
            </div>

            <!-- Kanal içi arama -->
            <form v-if="searchOpen" role="search" class="relative ml-auto w-full max-w-60 shrink-0 sm:max-w-72" @submit.prevent="search">
                <label for="channel-search" class="sr-only">{{ $t(':name kanalında ara', {name: channel.name}) }}</label>
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle"/>
                <input id="channel-search" ref="searchInput" v-model="query" type="search" enterkeyhint="search"
                       autocomplete="off" :placeholder="$t('Kanalda ara')"
                       class="block h-9 w-full rounded-full border border-line bg-surface shadow-card pr-9 pl-9 text-sm placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15"
                       @keydown.esc="closeSearch">
                <button type="button" class="absolute top-1/2 right-1.5 flex size-7 -translate-y-1/2 items-center justify-center rounded-full text-fg-muted hover:bg-muted"
                        :aria-label="$t('Aramayı kapat')" @click="closeSearch">
                    <X class="size-4"/>
                </button>
            </form>
            <button v-else type="button"
                    class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full text-fg-muted transition-colors hover:bg-muted hover:text-fg"
                    aria-label="Kanalda ara" @click="openSearch">
                <Search class="size-5"/>
            </button>
        </div>
    </nav>

    <div class="pt-8 sm:px-6">
        <slot :owner="owner"/>
    </div>
</AppLayout>
</template>
