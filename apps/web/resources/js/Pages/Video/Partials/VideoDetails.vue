<script setup>
    import {computed, ref, watch} from "vue";
    import {Link, usePage} from "@inertiajs/vue3";
    import {BellRing, Bookmark, BookmarkCheck, Flag, Keyboard, Share2} from "@lucide/vue";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import VoteButtons from "@Components/VoteButtons.vue";
    import SaveToPlaylistDialog from "@Components/Playlist/SaveToPlaylistDialog.vue";
    import DownloadButton from "@Components/Downloads/DownloadButton.vue";
    import RichText from "@Components/RichText.vue";
    import ReportDialog from "@Components/ReportDialog.vue";
    import ShareDialog from "./ShareDialog.vue";
    import {playerTime, seekTo} from "@Composables/usePlayerControl.js";
    import {chapterAt, parseChapters} from "@Utils/chapters.js";
    import {formatDuration, formatCompactNumber} from "@Utils/format.js";
    import {useSubscription} from "@Composables/useSubscription.js";
    import {useAuthPrompt} from "@Composables/useAuthPrompt.js";
    import {intlLocale} from "@Utils/i18n.js";

    const props = defineProps({
        video: {
            type: Object,
            required: true,
        },
        saved: Boolean,
    })

    const emit = defineEmits(['show-shortcuts'])

    const page = usePage()
    const channel = props.video.channel
    const channelUrl = route('channel.home', {identifier: channel.identifier})

    const {subscribed, owner, count, processing, toggleSubscription} = useSubscription(channel, page.props.auth.user)

    // Paylaş: zamanlı bağlantı, sosyal ağlar ve yerleştirme kodu tek pencerede
    const shareOpen = ref(false)

    // Kaydet: "Daha sonra izle" ve kullanıcının listeleri tek pencerede
    const {requireAuth} = useAuthPrompt()
    const saved = ref(props.saved)
    const saveDialogOpen = ref(false)

    const openSaveDialog = () => requireAuth() && (saveDialogOpen.value = true)

    // Şikayet: giriş gerekir; kendi videosunda gösterilmez
    const reportOpen = ref(false)
    const openReport = () => requireAuth() && (reportOpen.value = true)

    // Abone olunca zil sallanır, kaydedince simge büyür (sayfa açılışında değil)
    const ring = ref(false)
    const savedPop = ref(false)
    watch(subscribed, value => ring.value = value)
    watch(saved, value => savedPop.value = value)

    const expanded = ref(false)
    // Açıklama yüksekliği canlanarak açılır: kapalıyken 2 satır, açıkken içeriğin tamamı
    const descriptionText = ref(null)
    const descriptionMaxHeight = computed(() => {
        if (!hasLongDescription.value) return 'none'
        return expanded.value ? `${descriptionText.value?.scrollHeight ?? 0}px` : '2.5rem'
    })
    const hasLongDescription = computed(() => (props.video.description?.length ?? 0) > 160
        || (props.video.description?.split('\n').length ?? 0) > 2)

    // Bölümler: açıklamadaki "0:00 Giriş" satırlarından; oynayan bölüm vurgulanır
    const chapters = computed(() => parseChapters(props.video.description, props.video.duration))
    const currentChapter = computed(() => chapterAt(chapters.value, playerTime.value))

    const exactViews = computed(() => new Intl.NumberFormat(intlLocale).format(props.video.view_count ?? 0))
    const exactDate = computed(() => new Intl.DateTimeFormat(intlLocale, {dateStyle: 'long'}).format(new Date(props.video.created_at)))
</script>

<template>
<!-- Başlık, kanal satırı, açıklama ve bölümler sırayla belirir -->
<section class="stagger mt-4">
    <h1 class="text-xl leading-snug font-bold tracking-tight text-balance sm:text-2xl">{{ video.title }}</h1>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
        <!-- Kanal -->
        <div class="flex min-w-0 items-center gap-3 max-sm:w-full">
            <Link :href="channelUrl" class="shrink-0 rounded-full">
                <Avatar :src="channel.channel_photo_url" :name="channel.name" size="lg"/>
            </Link>
            <div class="min-w-0 max-sm:flex-1">
                <Link :href="channelUrl" class="block truncate font-semibold hover:text-fg-muted">{{ channel.name }}</Link>
                <p class="text-xs text-fg-muted">{{ $tc(':count abone', count, {count: formatCompactNumber(count)}) }}</p>
            </div>
            <Button v-if="!owner" class="sm:ml-2" :variant="subscribed ? 'secondary' : 'primary'"
                    :disabled="processing" :aria-pressed="subscribed" @click="toggleSubscription">
                <BellRing v-if="subscribed" class="size-4" :class="ring && 'animate-bell'" @animationend="ring = false"/>
                {{ subscribed ? $t('Abone olundu') : $t('Abone ol') }}
            </Button>
            <Button v-else variant="secondary" class="sm:ml-2"
                    :href="route('channel-dashboard.videos.edit', {video: video.id})">
                {{ $t('Videoyu düzenle') }}
            </Button>
        </div>

        <!-- Aksiyonlar: telefonda tek satır, yana kaydırılır -->
        <div class="flex items-center gap-2 max-sm:-mx-4 max-sm:-my-2 max-sm:w-[calc(100%+2rem)] max-sm:overflow-x-auto max-sm:px-4 max-sm:py-2 max-sm:[scrollbar-width:none] sm:flex-wrap">
            <VoteButtons variant="pill" :entity-id="video.id" :summary="video"/>
            <Button variant="secondary" aria-haspopup="dialog" @click="openSaveDialog">
                <BookmarkCheck v-if="saved" class="size-4" :class="savedPop && 'animate-pop'" @animationend="savedPop = false"/>
                <Bookmark v-else class="size-4"/>
                {{ saved ? $t('Kaydedildi') : $t('Kaydet') }}
            </Button>
            <DownloadButton :video="video"/>
            <Button variant="secondary" aria-haspopup="dialog" @click="shareOpen = true">
                <Share2 class="size-4"/>
                {{ $t('Paylaş') }}
            </Button>
            <Button v-if="!owner" variant="ghost" size="icon" :aria-label="$t('Şikayet et')" :title="$t('Şikayet et')"
                    aria-haspopup="dialog" @click="openReport">
                <Flag class="size-5"/>
            </Button>
            <Button variant="ghost" size="icon" class="max-sm:hidden" :aria-label="$t('Klavye kısayolları (?)')"
                    :title="$t('Klavye kısayolları (?)')" @click="emit('show-shortcuts')">
                <Keyboard class="size-5"/>
            </Button>
        </div>
    </div>

    <!-- Açıklama -->
    <div :class="!expanded && hasLongDescription && 'cursor-pointer hover:bg-muted-strong'"
         class="mt-4 rounded-2xl bg-muted p-3 text-sm transition-colors sm:p-4"
         @click="!expanded && hasLongDescription && (expanded = true)">
        <p class="font-semibold">
            <span :title="$tc(':count görüntülenme', video.view_count, {count: exactViews})">
                {{ $tc(':count görüntülenme', video.view_count, {count: expanded ? exactViews : formatCompactNumber(video.view_count)}) }}
            </span>
            <span class="ml-2" :title="exactDate">{{ expanded ? exactDate : video.video_created_at }}</span>
        </p>

        <!-- Kategori ve etiketler ana sayfadaki filtreye götürür; tıklama açıklamayı genişletmez -->
        <p v-if="video.category || video.tags?.length" class="mt-1 flex flex-wrap gap-x-2 font-medium">
            <Link v-if="video.category" :href="route('home', {category: video.category})"
                  class="text-fg-muted hover:text-fg" @click.stop>{{ video.category_label }}</Link>
            <Link v-for="tag in video.tags" :key="tag.id" :href="route('home', {tag: tag.slug})"
                  class="text-accent hover:underline" @click.stop>#{{ tag.name }}</Link>
        </p>

        <!-- Açıklamadaki 1:23 gibi zamanlar oynatıcıyı o ana götürür, @kanal bağlanır -->
        <!-- Kısaltılmışken alt kısım solar; açılınca yükseklik canlanır -->
        <div v-if="video.description" class="mt-1 overflow-hidden transition-[max-height] duration-300 ease-out"
             :class="!expanded && hasLongDescription && '[mask-image:linear-gradient(to_bottom,black_45%,transparent)]'"
             :style="{maxHeight: descriptionMaxHeight}">
            <p ref="descriptionText" class="whitespace-pre-line">
                <RichText :text="video.description" :duration="video.duration"/>
            </p>
        </div>
        <p v-else class="mt-1 text-fg-muted italic">{{ $t('Açıklama eklenmemiş.') }}</p>

        <button v-if="hasLongDescription" type="button" class="mt-2 font-semibold"
                @click.stop="expanded = !expanded">
            {{ expanded ? $t('Daha az göster') : $t('...daha fazla') }}
        </button>
    </div>

    <SaveToPlaylistDialog v-model:open="saveDialogOpen" v-model:saved="saved" :video-id="video.id"/>
    <ReportDialog v-if="!owner" v-model:open="reportOpen" type="video" :id="video.id"/>
    <ShareDialog v-model:open="shareOpen" :video="video"/>

    <!-- Bölümler -->
    <section v-if="chapters.length" id="chapters" class="mt-4 scroll-mt-24" aria-labelledby="chapters-title">
        <h2 id="chapters-title" class="mb-2 text-sm font-semibold">{{ $t('Bölümler') }}</h2>
        <ol class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-2 [scrollbar-width:thin] sm:mx-0 sm:px-0">
            <li v-for="(chapter, index) in chapters" :key="chapter.start" class="shrink-0">
                <button type="button" :aria-current="chapter === currentChapter ? 'true' : undefined"
                        class="flex w-44 flex-col items-start gap-1 rounded-xl border px-3 py-2 text-left transition-colors"
                        :class="chapter === currentChapter ? 'border-accent bg-accent-soft' : 'border-line hover:bg-muted'"
                        @click="seekTo(chapter.start)">
                    <span class="text-xs font-semibold text-accent tabular-nums">{{ formatDuration(chapter.start) }}</span>
                    <span class="line-clamp-2 text-sm leading-snug font-medium">{{ index + 1 }}. {{ chapter.title }}</span>
                </button>
            </li>
        </ol>
    </section>
</section>
</template>
