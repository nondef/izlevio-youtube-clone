<script setup>
    import {computed, onMounted, onUnmounted, ref, watch} from "vue";
    import {Link, router, usePage} from "@inertiajs/vue3";
    import {Bell, BellOff, CheckCheck, MessageSquare, PlaySquare, Reply, Settings, ThumbsUp, X} from "@lucide/vue";
    import {PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger} from "reka-ui";
    import Avatar from "../ui/Avatar.vue";
    import Button from "../ui/Button.vue";
    import {listenForNotifications} from "@Services/realtime.js";
    import {timeAgo} from "@Utils/date.js";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const page = usePage()
    const toast = useToast()

    const open = ref(false)
    const unread = ref(page.props.auth.unreadNotifications ?? 0)

    // Her sayfa geçişinde sunucudaki sayı gelir
    watch(() => page.props.auth.unreadNotifications, value => unread.value = value ?? 0)

    // ---- Liste ----

    const items = ref([])
    const nextCursor = ref(null)
    const loaded = ref(false)
    const loading = ref(false)

    const fetchPage = async (cursor = null) => {
        loading.value = true

        try {
            const {data} = await axios.get(route('notifications.index'), {params: {cursor}})

            items.value = cursor ? [...items.value, ...data.notifications.data] : data.notifications.data
            nextCursor.value = data.notifications.next_cursor
            unread.value = data.unread
            loaded.value = true
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    // Açılınca her seferinde ilk sayfa yenilenir; eski liste o sırada görünür kalır
    watch(open, value => value && fetchPage())

    // ---- Canlı bildirimler ----

    let stopListening = () => {}

    // Canlı gelen bildirim: zil sallanır, listede kısa bir süre vurgulanır
    const ringing = ref(false)
    const fresh = ref(new Set())
    let freshTimer = null

    const ring = () => {
        ringing.value = false
        requestAnimationFrame(() => ringing.value = true)
    }

    onMounted(() => {
        stopListening = listenForNotifications(page.props.auth.user?.id, ({id, type, ...data}) => {
            unread.value++
            ring()

            if (loaded.value) {
                items.value.unshift({id, type, data, read_at: null, created_at: new Date().toISOString()})
                fresh.value = new Set([...fresh.value, id])
                clearTimeout(freshTimer)
                freshTimer = setTimeout(() => fresh.value = new Set(), 2400)
            }
        })
    })

    onUnmounted(() => {
        stopListening()
        clearTimeout(freshTimer)
    })

    // ---- İşlemler ----

    const markRead = notification => {
        if (notification.read_at) return

        notification.read_at = new Date().toISOString()
        unread.value = Math.max(0, unread.value - 1)

        axios.post(route('notifications.read', notification.id)).catch(() => {})
    }

    // "Tümünü okundu say": noktalar yukarıdan aşağı sırayla söner
    const sweeping = ref(false)
    let sweepTimer = null

    const markAllRead = async () => {
        const now = new Date().toISOString()
        sweeping.value = true
        clearTimeout(sweepTimer)
        sweepTimer = setTimeout(() => sweeping.value = false, 30 * items.value.length + 300)

        items.value.forEach(notification => notification.read_at ??= now)
        unread.value = 0

        try {
            await axios.post(route('notifications.read-all'))
        } catch (error) {
            toast.error(error)
        }
    }

    const remove = async notification => {
        items.value = items.value.filter(item => item.id !== notification.id)

        if (!notification.read_at) unread.value = Math.max(0, unread.value - 1)

        try {
            await axios.delete(route('notifications.destroy', notification.id))
        } catch (error) {
            toast.error(error)
        }
    }

    const visit = notification => {
        markRead(notification)
        open.value = false

        router.visit(route('view', {v: notification.data.video.id}))
    }

    // ---- Görünüm ----

    const kinds = {
        comment: {icon: MessageSquare, text: () => t('videonuza yorum yaptı')},
        reply: {icon: Reply, text: () => t('yorumunuza yanıt verdi')},
        like: {icon: ThumbsUp, text: data => data.subject === 'comment' ? t('yorumunuzu beğendi') : t('videonuzu beğendi')},
        new_video: {icon: PlaySquare, text: () => t('yeni bir video yükledi')},
    }

    const describe = ({type, data}) => ({
        icon: kinds[type]?.icon ?? Bell,
        text: kinds[type]?.text(data) ?? '',
        // Yorum içeren bildirimlerde yorum, diğerlerinde video başlığı
        detail: data.comment ? `“${data.comment.excerpt}”` : data.video?.title,
    })

    const badge = computed(() => unread.value > 99 ? '99+' : unread.value)
</script>

<template>
<PopoverRoot v-model:open="open">
    <PopoverTrigger as-child>
        <Button variant="ghost" size="icon" class="relative"
                :aria-label="unread ? $t('Bildirimler (:count okunmamış)', {count: unread}) : $t('Bildirimler')">
            <Bell :class="ringing && 'animate-bell'" class="size-5" @animationend="ringing = false"/>
            <!-- Sayı değişince rozet zıplar, ilk gelişte büyüyerek belirir -->
            <Transition enter-from-class="scale-0" leave-to-class="scale-0"
                        enter-active-class="transition-[scale] duration-300 ease-[cubic-bezier(0.3,1.5,0.5,1)]" leave-active-class="transition-[scale] duration-150">
                <span v-if="unread"
                      class="absolute top-1 right-1 flex h-4 min-w-4 items-center justify-center overflow-hidden rounded-full bg-red-600 px-1 text-[10px] leading-none font-bold text-white ring-2 ring-canvas">
                    <Transition name="count" mode="out-in">
                        <span :key="badge" class="inline-block">{{ badge }}</span>
                    </Transition>
                </span>
            </Transition>
        </Button>
    </PopoverTrigger>

    <PopoverPortal>
        <PopoverContent align="end" :side-offset="8" :collision-padding="8"
                        class="z-50 flex max-h-[min(36rem,calc(100dvh-5rem))] w-[26rem] max-w-[calc(100vw-1rem)] flex-col overflow-hidden rounded-2xl border border-line bg-surface-raised shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <!-- Başlık -->
            <div class="flex items-center gap-1 border-b border-line py-2 pr-2 pl-4">
                <h2 class="flex-1 text-base font-bold">{{ $t('Bildirimler') }}</h2>
                <Button variant="ghost" size="sm" :disabled="!unread" @click="markAllRead" class="group/read">
                    <CheckCheck class="size-4 group-hover/read:animate-[like-pop_450ms_cubic-bezier(0.3,1.5,0.5,1)]"/>
                    {{ $t('Tümünü okundu say') }}
                </Button>
                <Button variant="ghost" size="icon-sm" :aria-label="$t('Bildirim ayarları')" class="group/settings"
                        :href="`${route('settings.index')}#bildirimler`" @click="open = false">
                    <Settings class="size-4 transition-transform duration-500 group-hover/settings:rotate-90"/>
                </Button>
            </div>

            <!-- İlk yükleme -->
            <ul v-if="!loaded" class="skeleton space-y-1 p-2" aria-hidden="true">
                <li v-for="index in 4" :key="index" class="flex gap-3 rounded-xl px-2 py-3">
                    <span class="size-10 shrink-0 rounded-full bg-muted"></span>
                    <span class="flex-1 space-y-2 pt-1">
                        <span class="block h-3 w-4/5 rounded bg-muted"></span>
                        <span class="block h-3 w-2/5 rounded bg-muted"></span>
                    </span>
                    <span class="aspect-video w-20 shrink-0 rounded-lg bg-muted"></span>
                </li>
            </ul>

            <!-- Boş -->
            <div v-else-if="!items.length" class="flex animate-fade-in flex-col items-center px-6 py-12 text-center">
                <span class="flex size-14 animate-pop-in items-center justify-center rounded-full bg-muted text-fg-muted">
                    <BellOff class="size-6 animate-bob"/>
                </span>
                <p class="mt-4 text-sm font-semibold">{{ $t('Henüz bildiriminiz yok') }}</p>
                <p class="mt-1 text-sm text-fg-muted">
                    {{ $t('Videolarınıza gelen yorumlar, beğeniler ve abone olduğunuz kanalların yeni videoları burada görünür.') }}
                </p>
            </div>

            <!-- Liste -->
            <!-- Satırlar sırayla gelir; kaldırılan satır sola kayarak söner, altındakiler yukarı kayar -->
            <TransitionGroup v-else tag="ul" name="row"
                             class="stagger relative flex-1 overflow-y-auto overscroll-contain p-1.5 scrollbar-thin">
                <li v-for="(notification, index) in items" :key="notification.id" class="group relative">
                    <button type="button"
                            :class="fresh.has(notification.id) && 'animate-highlight'"
                            class="flex w-full items-start gap-3 rounded-xl py-2.5 pr-9 pl-2 text-left transition-colors hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                            @click="visit(notification)">
                        <!-- Okunmadı noktası: okununca küçülerek söner -->
                        <span class="mt-4 size-1.5 shrink-0 rounded-full bg-accent transition-[scale,opacity] duration-300"
                              :class="notification.read_at ? 'scale-0 opacity-0' : 'scale-100'"
                              :style="sweeping ? {transitionDelay: `${index * 30}ms`} : null"
                              :aria-label="notification.read_at ? undefined : $t('Okunmadı')"></span>

                        <span class="relative shrink-0">
                            <Avatar :src="notification.data.actor?.photo" :name="notification.data.actor?.name ?? ''"/>
                            <span class="absolute -right-1 -bottom-1 flex size-5 items-center justify-center rounded-full bg-surface-raised text-fg-muted ring-1 ring-line transition-[scale,color] group-hover:scale-110 group-hover:text-accent">
                                <component :is="describe(notification).icon" class="size-3"/>
                            </span>
                        </span>

                        <span class="min-w-0 flex-1">
                            <span class="block text-sm leading-snug transition-colors duration-300"
                                  :class="notification.read_at ? 'text-fg-muted' : 'text-fg'">
                                <span class="font-semibold text-fg">{{ notification.data.actor?.name }}</span>
                                {{ describe(notification).text }}
                            </span>
                            <span v-if="describe(notification).detail"
                                  class="mt-0.5 line-clamp-2 text-sm break-words text-fg-muted">
                                {{ describe(notification).detail }}
                            </span>
                            <span class="mt-1 block text-xs text-fg-subtle">{{ timeAgo(notification.created_at) }}</span>
                        </span>

                        <span v-if="notification.data.video?.thumbnail" class="w-20 shrink-0 overflow-hidden rounded-lg bg-muted">
                            <img :src="notification.data.video.thumbnail" alt="" loading="lazy"
                                 class="aspect-video w-full object-cover transition-transform duration-300 group-hover:scale-105">
                        </span>
                    </button>

                    <button type="button" :aria-label="$t('Bildirimi kaldır')"
                            class="absolute top-2 right-1.5 flex size-7 items-center justify-center rounded-full text-fg-muted opacity-0 transition hover:bg-muted-strong hover:text-fg focus-visible:opacity-100 group-hover:opacity-100 max-sm:opacity-100"
                            @click="remove(notification)">
                        <X class="size-4 transition-transform hover:rotate-90"/>
                    </button>
                </li>

                <li v-if="nextCursor" key="more" class="p-1">
                    <Button variant="ghost" size="sm" class="w-full" :loading="loading" @click="fetchPage(nextCursor)">
                        {{ $t('Daha fazla göster') }}
                    </Button>
                </li>
            </TransitionGroup>

            <div class="border-t border-line px-4 py-2 text-center">
                <Link :href="`${route('settings.index')}#bildirimler`" class="text-xs font-medium text-fg-muted hover:text-fg"
                      @click="open = false">
                    {{ $t('Hangi bildirimleri alacağınızı seçin') }}
                </Link>
            </div>
        </PopoverContent>
    </PopoverPortal>
</PopoverRoot>
</template>
