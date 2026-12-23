<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { useIntersectionObserver, useMediaQuery, useMutationObserver } from "@vueuse/core";
import Plyr from "plyr";
import Hls from "hls.js";
import "plyr/dist/plyr.css";
import "../../../../css/player.css";
import { ChevronsLeft, ChevronsRight, Hourglass, Maximize2, Pause, Play, RotateCcw, X } from "@lucide/vue";
import { plyrBaseOptions } from "@Config/plyr.js";
import { closestHeight } from "@Utils/video.js";
import { playerPreferences } from "@Composables/usePlayerPreferences.js";
import {
    keepDetachedPlayer,
    markContinuePlayback,
    playerTime,
    registerSeek,
    releaseDetachedPlayer,
    takeContinuePlayback,
} from "@Composables/usePlayerControl.js";
import { chapterAt, parseChapters } from "@Utils/chapters.js";
import { formatDuration } from "@Utils/format.js";
import { prefersReducedMotion, supportsViewTransitions } from "@Utils/viewTransition.js";
import {t} from "@Utils/i18n.js";

const props = defineProps({
    video: {
        type: Object,
        required: true,
    },
    // Oturumdaki kullanıcının kanalı bu videoyu daha önce izledi mi?
    watched: Boolean,
    // Başlangıç saniyesi: kaldığı yer ya da paylaşılan zaman (?t=)
    startAt: Number,
    // startAt kaldığı yerden mi geliyor? (bildirim gösterilir)
    resumed: Boolean,
    // Video bitince açılacak video: {id, title, video_thumbnail, channel, href, from}
    next: Object,
})

const page = usePage()
const root = ref(null)
const videoElement = ref(null)

let player = null
let hls = null

// ---- Resim içinde resim devri ----

// Başka bir sayfadan, resim içinde resim olarak oynamaya devam eden video varsa kapanır
// (bkz. detach); bu video kendiliğinden başlar. Aynı videoya dönüldüyse kaldığı andan sürer.
const handoff = releaseDetachedPlayer()
if (handoff) markContinuePlayback()

const startTime = handoff?.id === props.video.id ? handoff.time : props.startAt

// Sayfadan ayrıldı, yalnızca resim içinde resim penceresinde oynuyor
let detached = false

// ---- Bölümler: açıklamadaki "0:00 Giriş" satırlarından ----

const chapters = computed(() => parseChapters(props.video.description, props.video.duration))

// Plyr işaret etiketlerini innerHTML ile yazar; başlıklar kullanıcı metni olduğu için kaçırılır
const escapeHtml = text => text.replace(/[&<>"']/g, char => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
})[char])

// Sıradaki videoya otomatik geçişte ya da Ayarlar → Oynatma'da açıksa kendiliğinden başlar
const baseOptions = {
    ...plyrBaseOptions,
    speed: { ...plyrBaseOptions.speed, selected: playerPreferences.value.speed },
    autoplay: takeContinuePlayback() || playerPreferences.value.autoplay,
    markers: {
        enabled: chapters.value.length > 0,
        points: chapters.value.slice(1).map(chapter => ({ time: chapter.start, label: escapeHtml(chapter.title) })),
    },
}

let chapterButton = null
const currentChapter = ref(null)

// Kontrol çubuğunda, sürenin yanında o anki bölümün adı; tıklayınca açıklamadaki listeye gider
const addChapterTitle = () => {
    const anchor = player.elements.display.duration ?? player.elements.display.currentTime
    if (!chapters.value.length || !anchor) return

    chapterButton = document.createElement('button')
    chapterButton.type = 'button'
    chapterButton.className = 'plyr__controls__item plyr__control chapter-title'
    chapterButton.addEventListener('click', () => document.getElementById('chapters')?.scrollIntoView({
        behavior: 'smooth',
        block: 'center'
    }))
    anchor.after(chapterButton)
    updateChapter()
}

const updateChapter = () => {
    const chapter = chapterAt(chapters.value, player?.currentTime ?? 0)
    if (chapter === currentChapter.value) return

    currentChapter.value = chapter
    if (chapterButton) {
        chapterButton.textContent = chapter ? `• ${chapter.title}` : ''
        chapterButton.setAttribute('aria-label', chapter ? t('Bölüm: :title. Bölüm listesine git', {title: chapter.title}) : t('Bölümler'))
    }
}

// ---- İzlenme ve konum ----

// İzlenme, videonun %5'i oynatıldığında bir kez kaydedilir
const trackView = () => {
    if (props.watched || !page.props.auth.channel) {
        return
    }

    const onTimeUpdate = () => {
        if (player.duration && player.currentTime / player.duration > 0.05) {
            player.off('timeupdate', onTimeUpdate)
            axios.put(route('watch.history.update', { video: props.video.id })).catch(() => {
            })
        }
    }

    player.on('timeupdate', onTimeUpdate)
}

let lastSaved = startTime ?? 0

// Sayfa kapanırken de gitsin diye fetch + keepalive; CSRF için Laravel'in XSRF çerezi
const saveProgress = (position = player?.currentTime) => {
    if (!page.props.auth.channel || position === undefined || Math.abs(position - lastSaved) < 3) {
        return
    }

    lastSaved = position
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '')

    fetch(route('watch.progress', { video: props.video.id }), {
        method: 'POST',
        keepalive: true,
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-XSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({ position: Math.floor(position) }),
    }).catch(() => {
    })
}

const trackProgress = () => {
    player.on('timeupdate', () => {
        if (!detached) playerTime.value = player.currentTime
        updateChapter()
        // Geri sarınca fark eksiye düşer; mutlak değer olmadan yeni konum eski konum geçilene dek kaydedilmezdi
        if (Math.abs(player.currentTime - lastSaved) >= 15) saveProgress()
    })
    player.on('pause', () => saveProgress())
    player.on('seeked', () => !player.playing || saveProgress())
}

const onPageHide = () => saveProgress()

// ---- Kaldığı yerden devam bildirimi ----

const resumeNotice = ref(false)
let resumeTimer = null

const showResumeNotice = () => {
    if (!props.resumed) return
    resumeNotice.value = true
    resumeTimer = setTimeout(() => resumeNotice.value = false, 6000)
}

const restart = () => {
    player.currentTime = 0
    player.play()
    resumeNotice.value = false
}

// ---- Video bitince sıradaki (geri sayım) ----

const COUNTDOWN = 5
const countdown = ref(null)
let countdownTimer = null

const playNext = () => {
    cancelCountdown()
    markContinuePlayback()
    router.visit(props.next.href)
}

const cancelCountdown = () => {
    clearInterval(countdownTimer)
    countdown.value = null
}

const onEnded = () => {
    saveProgress(player.duration)

    // Sayfası kapanmış video bitince pencere de kapanır; başka sayfadayken sıradakine geçilmez
    if (detached) return releaseDetachedPlayer()

    if (!props.next) return

    countdown.value = COUNTDOWN
    countdownTimer = setInterval(() => --countdown.value <= 0 && playNext(), 1000)
}

// ---- Tiyatro modu ----

const theater = computed(() => playerPreferences.value.theater)
// Oynatıcı yeni boyutuna akarak geçer (View Transitions; bkz. app.css .layout-transition)
const toggleTheater = () => {
    const apply = () => playerPreferences.value.theater = !playerPreferences.value.theater

    if (!supportsViewTransitions || prefersReducedMotion() || document.visibilityState === 'hidden' || mini.value) {
        return apply()
    }

    const root = document.documentElement
    root.classList.add('layout-transition')

    const transition = document.startViewTransition(async () => {
        apply()
        await nextTick()
    })

    transition.ready.catch(() => {
    })
    transition.finished.finally(() => root.classList.remove('layout-transition'))
}
let theaterButton = null

// Plyr'ın kontrol çubuğuna, tam ekran butonunun soluna eklenir
const addTheaterButton = () => {
    const controls = player.elements.controls
    if (!controls) return

    theaterButton = document.createElement('button')
    theaterButton.type = 'button'
    theaterButton.className = 'plyr__controls__item plyr__control theater-toggle'
    theaterButton.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/></svg>'
    theaterButton.addEventListener('click', toggleTheater)
    updateTheaterButton()

    const fullscreen = player.elements.buttons.fullscreen
    fullscreen ? controls.insertBefore(theaterButton, fullscreen) : controls.appendChild(theaterButton)
}

const updateTheaterButton = () => {
    if (!theaterButton) return
    const label = theater.value ? t('Varsayılan görünüm (t)') : t('Tiyatro modu (t)')
    theaterButton.setAttribute('aria-label', label)
    theaterButton.setAttribute('aria-pressed', String(theater.value))
    theaterButton.title = label
}

watch(theater, updateTheaterButton)

// ---- Mini oynatıcı: aşağı kaydırınca video köşede oynamaya devam eder ----

const playing = ref(false)
const inView = ref(true)
const miniDismissed = ref(false)

useIntersectionObserver(root, ([entry]) => {
    inView.value = entry?.isIntersecting ?? true
    // Oynatıcıya geri dönünce kapatılan mini oynatıcı tekrar kullanılabilir
    if (inView.value) miniDismissed.value = false
}, { threshold: 0.25 })

const mini = computed(() => !inView.value && playing.value && !miniDismissed.value && countdown.value === null)

const backToPlayer = () => root.value?.scrollIntoView({ behavior: 'smooth', block: 'center' })

const closeMini = () => {
    miniDismissed.value = true
    player?.pause()
}

// ---- Ortam modu: koyu temada videonun renkleri oynatıcının arkasına yansır ----

const ambientCanvas = ref(null)
const isDark = ref(document.documentElement.classList.contains('dark'))
const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')

useMutationObserver(document.documentElement, () => {
    isDark.value = document.documentElement.classList.contains('dark')
}, { attributes: true, attributeFilter: ['class'] })

const ambient = computed(() => playerPreferences.value.ambient && isDark.value && !reducedMotion.value && !theater.value && !mini.value)
let ambientTimer = null

// Küçük bir tuvale saniyede 4 kare çizilir; bulanıklaştırma CSS ile
const drawAmbient = () => {
    const canvas = ambientCanvas.value
    const video = videoElement.value
    if (!canvas || !video || video.readyState < 2) return

    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height)
}

const startAmbient = () => {
    clearInterval(ambientTimer)
    if (ambient.value) {
        drawAmbient()
        ambientTimer = setInterval(() => playing.value && drawAmbient(), 250)
    }
}

watch(ambient, startAmbient)

let ambientMenuItem = null

// Plyr'ın ayarlar menüsüne "Ortam modu" anahtarı eklenir
const addAmbientMenuItem = () => {
    const menu = player.elements.settings?.panels?.home?.querySelector('[role="menu"]')
    if (!menu) return

    ambientMenuItem = document.createElement('button')
    ambientMenuItem.type = 'button'
    ambientMenuItem.className = 'plyr__control ambient-toggle'
    ambientMenuItem.setAttribute('role', 'menuitemcheckbox')
    ambientMenuItem.innerHTML = `<span>${t('Ortam modu')}<span class="plyr__menu__value"></span></span>`
    ambientMenuItem.addEventListener('click', () => playerPreferences.value.ambient = !playerPreferences.value.ambient)
    menu.appendChild(ambientMenuItem)
    updateAmbientMenuItem()
}

const updateAmbientMenuItem = () => {
    if (!ambientMenuItem) return
    ambientMenuItem.setAttribute('aria-checked', String(playerPreferences.value.ambient))
    ambientMenuItem.querySelector('.plyr__menu__value').textContent = playerPreferences.value.ambient ? t('Açık') : t('Kapalı')
}

watch(() => playerPreferences.value.ambient, updateAmbientMenuItem)

// ---- Dokunmatik: sağa/sola çift dokunma 10 sn ileri/geri ----

const SEEK_STEP = 10
const tapFeedback = ref(null)
let lastTap = { time: 0, side: null }
let lastTouchAt = 0
let suppressClick = false
let feedbackTimer = null

const onPointerUp = event => {
    if (event.pointerType !== 'touch' || !player || event.target.closest('.plyr__controls, .plyr__menu, button')) return

    lastTouchAt = Date.now()
    const rect = event.currentTarget.getBoundingClientRect()
    const ratio = (event.clientX - rect.left) / rect.width
    const side = ratio < 0.4 ? 'back' : ratio > 0.6 ? 'forward' : null
    const now = Date.now()

    // İlk sarmadan sonra kısa süre tek dokunuşlar da sarmaya devam eder (YouTube gibi)
    const continuing = tapFeedback.value?.side === side
    const isDoubleTap = side && (continuing || (lastTap.side === side && now - lastTap.time < 300))

    lastTap = { time: now, side }

    if (!isDoubleTap) return

    // Bu dokunuşun Plyr'da oynat/duraklat yapmasını engelle
    suppressClick = true
    player.currentTime = Math.min(Math.max(player.currentTime + (side === 'forward' ? SEEK_STEP : -SEEK_STEP), 0), player.duration || Infinity)

    tapFeedback.value = { side, seconds: (continuing ? tapFeedback.value.seconds : 0) + SEEK_STEP }
    clearTimeout(feedbackTimer)
    feedbackTimer = setTimeout(() => tapFeedback.value = null, 700)
}

const onClickCapture = event => {
    if (suppressClick) {
        suppressClick = false
        event.stopPropagation()
        event.preventDefault()
    }
}

// Dokunmatikte çift dokunma sarar; Plyr'ın çift tıklamayla tam ekranı yalnızca farede kalır
const onDblClickCapture = event => {
    if (Date.now() - lastTouchAt < 600) {
        event.stopPropagation()
        event.preventDefault()
    }
}

// ---- Klavye: t = tiyatro, Shift+N = sıradaki ----

const onKeydown = event => {
    const target = event.target
    if (event.ctrlKey || event.metaKey || event.altKey
        || target.closest?.('input, textarea, select, [contenteditable="true"]')) {
        return
    }

    if (event.key === 't') {
        toggleTheater()
    } else if (event.key === 'N' && event.shiftKey && props.next) {
        playNext()
    }
}

// ---- Görünüm: sonraki butonu, tam ekran başlığı, yükleniyor, oynat/duraklat bildirimi ----

let nextButton = null

// Kontrol çubuğunda oynat butonunun yanına; sıradaki yoksa gizli
const addNextButton = () => {
    const play = player.elements.controls?.querySelector('[data-plyr="play"]')
    if (!play) return

    nextButton = document.createElement('button')
    nextButton.type = 'button'
    nextButton.className = 'plyr__controls__item plyr__control'
    nextButton.setAttribute('aria-label', t('Sonraki video (Shift+N)'))
    nextButton.title = t('Sonraki video (Shift+N)')
    nextButton.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M5 6.2v11.6a1 1 0 0 0 1.54.84L15 13.2V18a1 1 0 0 0 2 0V6a1 1 0 0 0-2 0v4.8L6.54 5.36A1 1 0 0 0 5 6.2Z"/></svg>'
    nextButton.addEventListener('click', () => props.next && playNext())
    play.after(nextButton)
    updateNextButton()
}

const updateNextButton = () => nextButton && (nextButton.hidden = !props.next)
watch(() => props.next, updateNextButton)

// Plyr kapsayıcısına: tam ekranda başlık ve arabelleğe alırken dönen gösterge (bkz. player.css)
const addOverlays = () => {
    const container = player.elements.container

    const title = document.createElement('div')
    title.className = 'player-title'
    title.setAttribute('aria-hidden', 'true')
    const strong = document.createElement('strong')
    strong.textContent = props.video.title
    const channel = document.createElement('span')
    channel.textContent = props.video.channel?.name ?? ''
    title.append(strong, channel)

    const spinner = document.createElement('div')
    spinner.className = 'player-spinner'
    spinner.setAttribute('aria-hidden', 'true')

    container.append(title, spinner)
}

// Oynat/duraklat yapılınca ortada kısa süre beliren ikon (ilk otomatik başlatmada ve bitişte değil)
const flash = ref(null)
let flashTimer = null
let firstPlay = true

const showFlash = type => {
    if (mini.value || player.ended) return

    flash.value = { type, key: Date.now() }
    clearTimeout(flashTimer)
    flashTimer = setTimeout(() => flash.value = null, 600)
}

// ---- Kurulum ----

const setup = () => {
    trackView()
    trackProgress()
    addTheaterButton()
    addChapterTitle()
    addAmbientMenuItem()
    addNextButton()
    addOverlays()
    player.on('play', () => firstPlay ? firstPlay = false : showFlash('play'))
    player.on('pause', () => showFlash('pause'))
    player.on('ended', onEnded)
    player.on('play', () => {
        playing.value = true
        // Bittikten sonra geri sarılıp oynatılırsa geri sayım iptal
        cancelCountdown()
    })
    player.on('pause', () => playing.value = false)
    player.on('ended', () => playing.value = false)
    player.on('loadeddata', startAmbient)
    player.on('seeked', drawAmbient)
    player.once('playing', showResumeNotice)

    registerSeek(seconds => {
        player.currentTime = seconds
        player.play()
        backToPlayer()
    })
}

onMounted(() => {
    const source = props.video.video_url

    playerTime.value = startTime ?? 0
    window.addEventListener('keydown', onKeydown)
    window.addEventListener('pagehide', onPageHide)

    if (!source) {
        return
    }

    if (!Hls.isSupported()) {
        // Safari HLS'i yerel olarak oynatır
        videoElement.value.src = source
        if (startTime) {
            videoElement.value.addEventListener('loadedmetadata', () => videoElement.value.currentTime = startTime, { once: true })
        }
        player = new Plyr(videoElement.value, baseOptions)
        setup()
        return
    }

    hls = new Hls({ startPosition: startTime || -1 })
    hls.loadSource(source)
    hls.attachMedia(videoElement.value)

    hls.on(Hls.Events.MANIFEST_PARSED, () => {
        const heights = [...new Set(hls.levels.map(level => level.height))].sort((a, b) => b - a)
        const preferred = playerPreferences.value.quality
            ? closestHeight(heights, playerPreferences.value.quality)
            : 0

        if (preferred) {
            hls.currentLevel = hls.levels.findIndex(level => level.height === preferred)
        }

        player = new Plyr(videoElement.value, {
            ...baseOptions,
            quality: {
                default: preferred,
                options: [0, ...heights],
                forced: true,
                onChange: height => {
                    const level = height === 0
                        ? -1
                        : hls.levels.findIndex(level => level.height === height)

                    // currentLevel tüm arabelleği boşaltır: yeni kalite inene kadar görüntü donar.
                    // Oynarken nextLevel kullanılır; eldeki parça bitince yeni kaliteye kesintisiz geçilir.
                    // Duraklatılmışken donma sorun değil; duran kare hemen yeni kaliteyle yenilenir.
                    if (videoElement.value?.paused) {
                        hls.currentLevel = level
                    } else {
                        hls.nextLevel = level
                    }
                },
            },
        })

        setup()
    })
})

onBeforeUnmount(() => {
    saveProgress()
    registerSeek(null)
    cancelCountdown()
    clearTimeout(resumeTimer)
    clearTimeout(feedbackTimer)
    clearInterval(ambientTimer)
    clearTimeout(flashTimer)
    window.removeEventListener('keydown', onKeydown)
    window.removeEventListener('pagehide', onPageHide)

    if (detach()) return

    player?.destroy()
    hls?.destroy()
})

/*
 * Video resim içinde resim penceresindeyken sayfa değişirse oynatıcı yok edilmez: gizli bir
 * kutuya taşınır ve pencerede oynamaya devam eder. Pencere kapanınca, video bitince ya da
 * yeni bir video sayfası açılınca kapatılır (bkz. usePlayerControl.js).
 */
const detach = () => {
    const video = videoElement.value

    if (!player || !video || document.pictureInPictureElement !== video || video.ended) {
        return false
    }

    detached = true
    // Plyr'ın sayfa geneli klavye kısayolları (boşluk, oklar) başka sayfada devreye girmesin
    player.listeners?.global?.(false)

    // Vue bu bileşenin öğelerini kaldırmadan önce oynatıcı belgede kalacağı yere alınır.
    // moveBefore (destekleyen tarayıcıda) öğeyi belgeden çıkarmadan taşır.
    const holder = document.createElement('div')
    holder.hidden = true
    document.body.appendChild(holder)

    const container = player.elements.container
    holder.moveBefore ? holder.moveBefore(container, null) : holder.appendChild(container)

    const id = props.video.id
    const instance = player
    const stream = hls

    const teardown = () => {
        video.removeEventListener('leavepictureinpicture', onLeave)

        const time = video.currentTime
        saveProgress(time)

        if (document.pictureInPictureElement === video) {
            document.exitPictureInPicture().catch(() => {
            })
        }

        instance.destroy()
        stream?.destroy()
        holder.remove()

        return { id, time }
    }

    // Pencere kullanıcı tarafından kapatıldı
    const onLeave = () => releaseDetachedPlayer()

    video.addEventListener('leavepictureinpicture', onLeave)
    keepDetachedPlayer(teardown)

    return true
}
</script>

<template>
    <!-- Dış kutu yer tutar; mini oynatıcıda iç çerçeve köşeye taşınır, video kesintisiz oynar -->
    <div ref="root" class="video-player vt-player relative isolate aspect-video w-full"
         @click.capture="onClickCapture" @dblclick.capture="onDblClickCapture">
        <!-- Ortam modu ışığı -->
        <canvas v-if="ambient && video.video_url" ref="ambientCanvas" width="32" height="18" aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 hidden size-full opacity-60 blur-3xl saturate-150 transition-opacity duration-1000 sm:block"></canvas>

        <div class="overflow-hidden bg-black"
             :class="mini
             ? 'mini-player animate-pop-in fixed right-4 bottom-[calc(1rem+var(--tabbar-h))] z-50 aspect-video w-[min(24rem,calc(100vw-2rem))] rounded-xl shadow-2xl ring-1 ring-white/10'
             : ['absolute inset-0', theater ? 'xl:rounded-none' : 'sm:rounded-2xl']"
             @pointerup="onPointerUp">
            <video v-if="video.video_url" ref="videoElement" playsinline :poster="video.video_thumbnail"
                   class="size-full"></video>

            <div v-else class="absolute inset-0">
                <img v-if="video.video_thumbnail" :src="video.video_thumbnail" alt=""
                     class="size-full object-cover opacity-40 blur-sm">
                <div
                    class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center text-white">
                    <Hourglass class="size-10 opacity-80"/>
                    <p class="text-lg font-semibold">{{ $t('Bu video henüz izlenmeye hazır değil') }}</p>
                    <p class="max-w-sm text-sm text-white/70">{{ $t('Video işleniyor olabilir. Biraz sonra tekrar deneyin.') }}</p>
                </div>
            </div>

            <!-- Mini oynatıcı: oynatıcıya dön / kapat -->
            <div v-if="mini"
                 class="absolute inset-x-0 top-0 z-30 flex justify-between bg-linear-to-b from-black/70 to-transparent p-1.5 text-white">
                <button type="button" class="flex size-8 items-center justify-center rounded-full hover:bg-white/20"
                        :aria-label="$t('Oynatıcıya dön')" :title="$t('Oynatıcıya dön')" @click="backToPlayer">
                    <Maximize2 class="size-4"/>
                </button>
                <button type="button" class="flex size-8 items-center justify-center rounded-full hover:bg-white/20"
                        :aria-label="$t('Mini oynatıcıyı kapat')" :title="$t('Kapat')" @click="closeMini">
                    <X class="size-4"/>
                </button>
            </div>

            <!-- Oynat/duraklat bildirimi -->
            <div v-if="flash" :key="flash.key" aria-hidden="true"
                 class="player-flash pointer-events-none absolute top-1/2 left-1/2 z-10 flex size-16 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white">
                <Play v-if="flash.type === 'play'" class="ml-0.5 size-7 fill-current"/>
                <Pause v-else class="size-7 fill-current"/>
            </div>

            <!-- Çift dokunma ile sarma -->
            <Transition leave-to-class="opacity-0" leave-active-class="transition duration-300">
                <div v-if="tapFeedback" aria-hidden="true"
                     class="pointer-events-none absolute inset-y-0 z-20 flex w-2/5 flex-col items-center justify-center gap-1 bg-white/10 text-white"
                     :class="tapFeedback.side === 'forward' ? 'right-0 rounded-l-[50%]' : 'left-0 rounded-r-[50%]'">
                    <ChevronsRight v-if="tapFeedback.side === 'forward'" class="size-8"/>
                    <ChevronsLeft v-else class="size-8"/>
                    <span class="text-sm font-semibold tabular-nums">{{ $tc(':count saniye', tapFeedback.seconds) }}</span>
                </div>
            </Transition>

            <!-- Kaldığı yerden devam -->
            <Transition enter-from-class="opacity-0 -translate-y-2" leave-to-class="opacity-0"
                        enter-active-class="transition" leave-active-class="transition">
                <div v-if="resumeNotice && !mini" role="status"
                     class="absolute top-3 left-3 z-10 flex items-center gap-3 rounded-full bg-black/80 py-1.5 pr-1.5 pl-4 text-sm text-white backdrop-blur">
                    <span class="tabular-nums">{{ $t(':time anından devam ediliyor', {time: formatDuration(startTime)}) }}</span>
                    <button type="button"
                            class="flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 font-medium hover:bg-white/25"
                            @click="restart">
                        <RotateCcw class="size-3.5"/>
                        {{ $t('Baştan başla') }}
                    </button>
                </div>
            </Transition>

            <!-- Sıradaki video geri sayımı -->
            <div v-if="countdown !== null && next"
                 class="animate-fade-in absolute inset-0 z-20 flex items-center justify-center bg-black/85 p-4 text-white">
                <div class="w-full max-w-md text-center">
                    <p class="text-sm text-white/70">{{ next.from }} · <span class="tabular-nums">{{ $tc(':count saniye içinde', countdown) }}</span></p>
                    <div class="mt-3 flex items-center gap-3 text-left">
                        <div class="relative w-36 shrink-0 overflow-hidden rounded-lg bg-white/10 sm:w-44">
                            <img :src="next.video_thumbnail" alt="" class="aspect-video w-full object-cover">
                            <!-- Geri sayım halkası -->
                            <svg class="absolute inset-0 m-auto size-12 -rotate-90" viewBox="0 0 48 48"
                                 aria-hidden="true">
                                <circle cx="24" cy="24" r="20" fill="rgb(0 0 0 / 0.5)" stroke="rgb(255 255 255 / 0.3)"
                                        stroke-width="3"/>
                                <circle cx="24" cy="24" r="20" fill="none" stroke="white" stroke-width="3"
                                        stroke-linecap="round"
                                        :stroke-dasharray="125.66" :stroke-dashoffset="125.66 * countdown / COUNTDOWN"
                                        class="transition-[stroke-dashoffset] duration-1000 ease-linear"/>
                            </svg>
                            <Play class="absolute inset-0 m-auto size-5 fill-current"/>
                        </div>
                        <div class="min-w-0">
                            <p class="line-clamp-2 font-semibold">{{ next.title }}</p>
                            <p v-if="next.channel" class="mt-1 truncate text-sm text-white/70">{{ next.channel }}</p>
                        </div>
                    </div>
                    <div class="mt-5 flex justify-center gap-2">
                        <button type="button"
                                class="h-9 rounded-full bg-white/15 px-4 text-sm font-medium hover:bg-white/25"
                                @click="cancelCountdown">{{ $t('İptal') }}
                        </button>
                        <button type="button"
                                class="h-9 rounded-full bg-white px-4 text-sm font-semibold text-black hover:bg-white/85"
                                @click="playNext">{{ $t('Şimdi oynat') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

