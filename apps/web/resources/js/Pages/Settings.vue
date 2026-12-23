<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import { useResizeObserver } from "@vueuse/core";
import {
    Bell,
    Download,
    Eye,
    EyeOff,
    History,
    KeyRound,
    Languages,
    LogOut,
    Monitor,
    MonitorSmartphone,
    Moon,
    Palette,
    PlayCircle,
    ShieldCheck,
    Smartphone,
    Sun,
    TriangleAlert,
    UserRound,
} from "@lucide/vue";
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from "reka-ui";
import AppLayout from "@/Layouts/AppLayout.vue";
import Avatar from "@Components/ui/Avatar.vue";
import Button from "@Components/ui/Button.vue";
import Field from "@Components/ui/Field.vue";
import TwoFactorSection from "@Components/Settings/TwoFactorSection.vue";
import PrivacySection from "@Components/Settings/PrivacySection.vue";
import NotificationsSection from "@Components/Settings/NotificationsSection.vue";
import PlaybackSection from "@Components/Settings/PlaybackSection.vue";
import LanguageSection from "@Components/Settings/LanguageSection.vue";
import { intlLocale, t, tc } from "@Utils/i18n.js";
import DownloadsSection from "@Components/Settings/DownloadsSection.vue";
import DeleteAccountSection from "@Components/Settings/DeleteAccountSection.vue";
import { useTheme } from "@Composables/useTheme.js";
import { useToast } from "@Composables/useToast.js";

const props = defineProps({
    sessions: Array,
    sessionsListed: Boolean,
    memberSince: String,
    twoFactor: Object,
    privacy: Object,
    notificationPreferences: Object,
    accountSummary: Object,
})

const page = usePage()
const toast = useToast()
const user = computed(() => page.props.auth.user)
const channel = computed(() => page.props.auth.channel)

// ---- Bölüm menüsü (kaydırınca etkin bölüm vurgulanır) ----
const sections = [
    { id: 'hesap', label: t('Hesap'), icon: UserRound },
    { id: 'guvenlik', label: t('Güvenlik'), icon: ShieldCheck },
    { id: 'oturumlar', label: t('Oturumlar'), icon: MonitorSmartphone },
    { id: 'bildirimler', label: t('Bildirimler'), icon: Bell },
    { id: 'gizlilik', label: t('Gizlilik'), icon: History },
    { id: 'oynatma', label: t('Oynatma'), icon: PlayCircle },
    { id: 'indirmeler', label: t('İndirmeler'), icon: Download },
    { id: 'gorunum', label: t('Görünüm'), icon: Palette },
    { id: 'dil', label: t('Dil'), icon: Languages },
    { id: 'hesabi-sil', label: t('Hesabı sil'), icon: TriangleAlert },
]
const activeSection = ref('hesap')

// Etkin bölümün vurgusu bölümden bölüme kayar (tek bir arka plan, konumu değişir)
const navList = ref(null)
const indicator = ref(null)

const moveIndicator = () => {
    const link = navList.value?.querySelector('[aria-current="location"]')
    if (!link) return

    indicator.value = {
        left: `${link.offsetLeft}px`,
        top: `${link.offsetTop}px`,
        width: `${link.offsetWidth}px`,
        height: `${link.offsetHeight}px`,
    }

    // Dar ekranda menü yatay kayar; etkin bölüm görünür kalsın (sayfa dikeyde kaymaz)
    const list = navList.value
    if (link.offsetLeft < list.scrollLeft || link.offsetLeft + link.offsetWidth > list.scrollLeft + list.clientWidth) {
        list.scrollTo({ left: link.offsetLeft - 16, behavior: 'smooth' })
    }
}

watch(activeSection, () => nextTick(moveIndicator))
// İlk konum mount anında (ResizeObserver ilk bildirimi gecikebilir)
onMounted(moveIndicator)
useResizeObserver(navList, moveIndicator)
const visibleSections = new Set()
let observer = null

// Ekranın üst yarısındaki ilk bölüm etkin sayılır; sayfa sonunda son bölüm
const updateActive = () => {
    const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4
    activeSection.value = atBottom
        ? sections.at(-1).id
        : sections.find(section => visibleSections.has(section.id))?.id ?? activeSection.value
}

onMounted(() => {
    observer = new IntersectionObserver(entries => {
        entries.forEach(entry => entry.isIntersecting
            ? visibleSections.add(entry.target.id)
            : visibleSections.delete(entry.target.id))
        updateActive()
    }, { rootMargin: '-80px 0px -50% 0px' })

    sections.forEach(section => {
        const element = document.getElementById(section.id)
        if (element) observer.observe(element)
    })

    window.addEventListener('scroll', updateActive, { passive: true })
})

onBeforeUnmount(() => {
    observer?.disconnect()
    window.removeEventListener('scroll', updateActive)
})

// ---- Hesap bilgileri ----
const profileForm = useForm({
    name: user.value.name,
    email: user.value.email,
})

const saveProfile = () => profileForm.put(route('user-profile-information.update'), {
    errorBag: 'updateProfileInformation',
    preserveScroll: true,
    onSuccess: () => {
        profileForm.defaults()
        toast.success(t('Hesap bilgileri güncellendi'))
    },
})

// ---- Parola ----
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
})
const revealPasswords = ref(false)
const passwordsMatch = computed(() => !passwordForm.password_confirmation
    || passwordForm.password === passwordForm.password_confirmation)

const savePassword = () => passwordForm.put(route('user-password.update'), {
    errorBag: 'updatePassword',
    preserveScroll: true,
    onSuccess: () => {
        passwordForm.reset()
        toast.success(t('Parolanız değiştirildi. Diğer cihazlardaki oturumlar kapatıldı.'))
    },
    onError: () => passwordForm.reset('password', 'password_confirmation'),
})

// ---- Oturumlar ----
const otherSessionCount = computed(() => props.sessions.filter(session => !session.is_current_device).length)
const logoutDialog = ref(false)
const logoutForm = useForm({ password: '' })

const logoutOtherSessions = () => logoutForm.delete(route('settings.other-browser-sessions.destroy'), {
    preserveScroll: true,
    onSuccess: () => {
        logoutDialog.value = false
        toast.success(t('Diğer cihazlardaki oturumlar kapatıldı'))
    },
    onFinish: () => logoutForm.reset(),
})

// ---- Görünüm ----
const { mode, setMode } = useTheme()
const themes = [
    { value: 'auto', label: t('Sistem'), description: t('Cihazınızın ayarını izler'), icon: Monitor },
    { value: 'light', label: t('Açık@@tema'), description: t('Her zaman açık tema'), icon: Sun },
    { value: 'dark', label: t('Koyu'), description: t('Her zaman koyu tema'), icon: Moon },
]

const memberSinceText = computed(() => new Intl.DateTimeFormat(intlLocale, {
    month: 'long',
    year: 'numeric'
}).format(new Date(props.memberSince)))
</script>

<template>
    <AppLayout :head-title="$t('Ayarlar')" :card="false" class="">
        <div class="mx-auto max-w-5xl pt-4">
            <!-- Profil özeti -->
            <header class="flex flex-wrap items-center gap-4 sm:gap-5">
                <Avatar :src="channel?.channel_photo_url" :name="channel?.name ?? user.name" size="xl-fixed"/>
                <div class="min-w-0 flex-1 basis-40">
                    <h1 class="text-2xl font-extrabold sm:text-3xl tracking-tight">{{ $t('Ayarlar') }}</h1>
                    <p class="mt-1 truncate text-fg-muted">{{ user.email }} · {{ $t(':date tarihinden beri üye', {date: memberSinceText}) }}</p>
                </div>
                <Button v-if="channel" variant="outline"
                        :href="route('channel-dashboard.settings.index', {channel: channel.id})">
                    {{ $t('Kanal ayarları') }}
                </Button>
            </header>

            <div class="mt-10 grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[200px_minmax(0,1fr)]">
                <!-- Bölüm menüsü -->
                <nav :aria-label="$t('Ayar bölümleri')" class="lg:sticky lg:top-24 lg:self-start">
                    <ul ref="navList" class="relative isolate -mx-4 flex gap-1 overflow-x-auto px-4 [scrollbar-width:none] sm:mx-0 sm:px-0 lg:flex-col">
                        <!-- Kayan vurgu -->
                        <li v-if="indicator" aria-hidden="true" :style="indicator"
                            class="pointer-events-none absolute -z-10 rounded-xl bg-muted transition-all duration-300 ease-out"></li>
                        <li v-for="section in sections" :key="section.id">
                            <a :href="`#${section.id}`"
                               :aria-current="activeSection === section.id ? 'location' : undefined"
                               :class="activeSection === section.id ? 'text-fg' : 'text-fg-muted hover:bg-muted/60 hover:text-fg'"
                               class="flex h-10 items-center gap-3 rounded-xl px-3 text-sm font-medium whitespace-nowrap transition-colors">
                                <component :is="section.icon" class="size-4"
                                           :class="activeSection === section.id && 'text-accent'"/>
                                {{ section.label }}
                            </a>
                        </li>
                    </ul>
                </nav>

                <div class="stagger space-y-8">
                    <!-- Hesap -->
                    <section id="hesap" class="scroll-mt-24 rounded-3xl border border-line bg-surface shadow-card"
                             aria-labelledby="hesap-title">
                        <form @submit.prevent="saveProfile">
                            <div class="p-6 sm:p-8">
                                <h2 id="hesap-title" class="text-lg font-bold">{{ $t('Hesap bilgileri') }}</h2>
                                <p class="mt-1 text-sm text-fg-muted">{{ $t('Giriş yaparken kullandığınız ad ve e-posta adresi.') }}</p>
                                <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <Field v-model="profileForm.name" :label="$t('Ad soyad')" autocomplete="name" required
                                           :error="profileForm.errors.name"/>
                                    <Field v-model="profileForm.email" :label="$t('E-posta')" type="email" autocomplete="email"
                                           required
                                           :error="profileForm.errors.email"/>
                                </div>
                            </div>
                            <div
                                class="flex items-center justify-end gap-2 rounded-b-3xl border-t border-line bg-muted/40 px-6 py-4 sm:px-8">
                                <Button variant="ghost" :disabled="!profileForm.isDirty" @click="profileForm.reset()">
                                    {{ $t('Geri al') }}
                                </Button>
                                <Button type="submit" :disabled="!profileForm.isDirty"
                                        :loading="profileForm.processing">{{ $t('Kaydet') }}
                                </Button>
                            </div>
                        </form>
                    </section>

                    <!-- Güvenlik -->
                    <div id="guvenlik" class="scroll-mt-24 space-y-8">
                        <section class="rounded-3xl border border-line bg-surface shadow-card" aria-labelledby="guvenlik-title">
                            <form @submit.prevent="savePassword">
                                <div class="p-6 sm:p-8">
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <h2 id="guvenlik-title" class="text-lg font-bold">{{ $t('Parolayı değiştir') }}</h2>
                                            <p class="mt-1 text-sm text-fg-muted">
                                                {{ $t('Uzun ve başka yerde kullanmadığınız bir parola seçin. Değiştirdiğinizde diğer cihazlardaki oturumlar kapanır.') }}
                                                
                                            </p>
                                        </div>
                                        <Button variant="ghost" size="icon-sm" :aria-pressed="revealPasswords"
                                                :aria-label="revealPasswords ? $t('Parolaları gizle') : $t('Parolaları göster')"
                                                @click="revealPasswords = !revealPasswords">
                                            <EyeOff v-if="revealPasswords" class="size-4"/>
                                            <Eye v-else class="size-4"/>
                                        </Button>
                                    </div>
                                    <div class="mt-6 grid gap-5 sm:max-w-md">
                                        <Field v-model="passwordForm.current_password" :label="$t('Mevcut parola')" required
                                               :type="revealPasswords ? 'text' : 'password'"
                                               autocomplete="current-password"
                                               :error="passwordForm.errors.current_password"/>
                                        <Field v-model="passwordForm.password" :label="$t('Yeni parola')" required
                                               :type="revealPasswords ? 'text' : 'password'" autocomplete="new-password"
                                               :hint="$t('En az 8 karakter.')" :error="passwordForm.errors.password"/>
                                        <Field v-model="passwordForm.password_confirmation" :label="$t('Yeni parola (tekrar)')"
                                               required
                                               :type="revealPasswords ? 'text' : 'password'" autocomplete="new-password"
                                               :error="passwordForm.errors.password_confirmation || (!passwordsMatch ? $t('Parolalar eşleşmiyor.') : '')"/>
                                    </div>
                                </div>
                                <div
                                    class="flex justify-end rounded-b-3xl border-t border-line bg-muted/40 px-6 py-4 sm:px-8">
                                    <Button type="submit" :loading="passwordForm.processing"
                                            :disabled="!passwordForm.current_password || !passwordForm.password || !passwordsMatch">
                                        <KeyRound class="size-4"/>
                                        {{ $t('Parolayı güncelle') }}
                                    </Button>
                                </div>
                            </form>
                        </section>

                        <TwoFactorSection :status="twoFactor"/>
                    </div>

                    <!-- Oturumlar -->
                    <section id="oturumlar" class="scroll-mt-24 rounded-3xl border border-line bg-surface shadow-card"
                             aria-labelledby="oturumlar-title">
                        <div class="p-6 sm:p-8">
                            <h2 id="oturumlar-title" class="text-lg font-bold">{{ $t('Açık oturumlar') }}</h2>
                            <p class="mt-1 text-sm text-fg-muted">
                                {{ $t('Hesabınıza giriş yapılmış cihazlar. Tanımadığınız bir cihaz görürseniz diğer oturumları kapatın ve parolanızı değiştirin.') }}
                                
                            </p>

                            <p v-if="!sessionsListed" class="mt-6 rounded-2xl bg-muted p-4 text-sm text-fg-muted">
                                {{ $t('Cihaz listesi şu an gösterilemiyor. Bu cihaz dışında açık kalmış olabilecek tüm oturumlarınızı yine de aşağıdan kapatabilirsiniz.') }}
                                
                            </p>

                            <ul v-else class="mt-6 divide-y divide-line">
                                <li v-for="(session, index) in sessions" :key="index"
                                    class="flex items-center gap-4 py-4 first:pt-0 last:pb-0">
                                <span
                                    :class="session.is_current_device ? 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400' : 'bg-muted text-fg-muted'"
                                    class="flex size-11 shrink-0 items-center justify-center rounded-2xl">
                                    <Monitor v-if="session.agent.is_desktop" class="size-5"/>
                                    <Smartphone v-else class="size-5"/>
                                </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-semibold">
                                            {{ session.agent.browser || $t('Bilinmeyen tarayıcı') }} ·
                                            {{ session.agent.platform || $t('Bilinmeyen sistem') }}
                                        </p>
                                        <p class="truncate text-xs text-fg-muted">
                                            {{ session.ip_address }} ·
                                            <span v-if="session.is_current_device"
                                                  class="font-semibold text-emerald-600 dark:text-emerald-400">{{ $t('Bu cihaz') }}</span>
                                            <span v-else>{{ $t('Son etkinlik :time', {time: session.last_active}) }}</span>
                                        </p>
                                    </div>
                                </li>
                            </ul>
                        </div>
                        <div v-if="otherSessionCount || !sessionsListed"
                             class="flex flex-wrap items-center justify-between gap-3 rounded-b-3xl border-t border-line bg-muted/40 px-6 py-4 sm:px-8">
                            <p class="text-sm text-fg-muted">
                                {{
                                    sessionsListed ? $tc(':count başka cihazda oturum açık.', otherSessionCount) : $t('Diğer cihazlardaki oturumlar')
                                }}
                            </p>
                            <Button variant="outline" @click="logoutDialog = true">
                                <LogOut class="size-4"/>
                                {{ $t('Diğer oturumları kapat') }}
                            </Button>
                        </div>
                    </section>

                    <div id="bildirimler" class="scroll-mt-24">
                        <NotificationsSection :preferences="notificationPreferences"/>
                    </div>

                    <div id="gizlilik" class="scroll-mt-24">
                        <PrivacySection :privacy="privacy"/>
                    </div>

                    <div id="oynatma" class="scroll-mt-24">
                        <PlaybackSection/>
                    </div>

                    <div id="indirmeler" class="scroll-mt-24">
                        <DownloadsSection/>
                    </div>

                    <!-- Görünüm -->
                    <section id="gorunum" class="scroll-mt-24 rounded-3xl border border-line bg-surface shadow-card p-6 sm:p-8"
                             aria-labelledby="gorunum-title">
                        <h2 id="gorunum-title" class="text-lg font-bold">{{ $t('Görünüm') }}</h2>
                        <p class="mt-1 text-sm text-fg-muted">{{ $t('Bu tercih bu tarayıcıda saklanır.') }}</p>
                        <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3" role="radiogroup" aria-labelledby="gorunum-title">
                            <button v-for="theme in themes" :key="theme.value" type="button" role="radio"
                                    :aria-checked="mode === theme.value" @click="setMode(theme.value, $event)"
                                    :class="mode === theme.value ? 'border-accent bg-accent-soft' : 'border-line hover:bg-muted/50'"
                                    class="flex flex-col items-start gap-3 rounded-2xl border p-4 text-left transition">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-muted text-fg-muted"
                                  :class="mode === theme.value && 'bg-accent text-accent-fg'">
                                <component :is="theme.icon" class="size-5"/>
                            </span>
                                <span>
                                <span class="block text-sm font-semibold">{{ theme.label }}</span>
                                <span class="block text-xs text-fg-muted">{{ theme.description }}</span>
                            </span>
                            </button>
                        </div>
                    </section>

                    <div id="dil" class="scroll-mt-24">
                        <LanguageSection/>
                    </div>

                    <div id="hesabi-sil" class="scroll-mt-24">
                        <DeleteAccountSection :summary="accountSummary"/>
                    </div>
                </div>
            </div>
        </div>

        <!-- Diğer oturumları kapatma onayı -->
        <DialogRoot v-model:open="logoutDialog">
            <DialogPortal>
                <DialogOverlay
                    class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
                <DialogContent
                    class="fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-line bg-surface-raised p-6 shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
                    <DialogTitle class="text-lg font-bold">{{ $t('Diğer oturumları kapat') }}</DialogTitle>
                    <DialogDescription class="mt-2 text-sm text-fg-muted">
                        {{ $t('Bu cihaz dışındaki tüm cihazlardan çıkış yapılacak. Devam etmek için parolanızı girin.') }}
                    </DialogDescription>
                    <form class="mt-5" @submit.prevent="logoutOtherSessions">
                        <Field v-model="logoutForm.password" :label="$t('Parola')" type="password"
                               autocomplete="current-password"
                               required autofocus :error="logoutForm.errors.password"/>
                        <div class="mt-6 flex justify-end gap-2">
                            <DialogClose as-child>
                                <Button variant="ghost">{{ $t('Vazgeç') }}</Button>
                            </DialogClose>
                            <Button type="submit" :loading="logoutForm.processing" :disabled="!logoutForm.password">
                                {{ $t('Oturumları kapat') }}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </DialogPortal>
        </DialogRoot>
    </AppLayout>
</template>
