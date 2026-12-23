<script setup>
    import {computed, onMounted, ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {useOnline} from "@vueuse/core";
    import {Download, HardDrive, Play, Trash2, WifiOff, X} from "@lucide/vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import NoContent from "@Components/NoContent.vue";
    import Button from "@Components/ui/Button.vue";
    import ConfirmDialog from "@Components/ui/ConfirmDialog.vue";
    import OfflinePlayer from "@Components/Downloads/OfflinePlayer.vue";
    import {useToast} from "@Composables/useToast.js";
    import {formatDuration, formatBytes} from "@Utils/format.js";
    import {cacheDownloadsPage, offlineSupported} from "@Services/offlineDownloads.js";
    import {useOfflineDownloads} from "@Composables/useOfflineDownloads.js";
    import {t, tc} from "@Utils/i18n.js";

    const toast = useToast()
    const online = useOnline()
    const {list, active, totalBytes, cancel, remove} = useOfflineDownloads()

    const activeList = computed(() => Object.entries(active).map(([id, item]) => ({id, ...item})))

    const playing = ref(null)
    const play = item => {
        playing.value = item
        window.scrollTo({top: 0, behavior: 'smooth'})
    }

    const quota = ref(null)

    onMounted(async () => {
        if (!offlineSupported) return

        const estimate = await navigator.storage?.estimate?.()
        quota.value = estimate?.quota ?? null

        if (!online.value) return

        // Sayfanın internetsiz açılabilen kopyası güncel tutulur
        cacheDownloadsPage()

        // Sahibi tarafından silinen ya da gizlenen videolar cihazdan da kaldırılır
        const ids = list.value.map(item => item.id)
        if (ids.length === 0) return

        try {
            const {data} = await axios.post(route('feed.downloads.check'), {ids})
            // ULID'ler veritabanında farklı harf büyüklüğüyle kayıtlı olabilir
            const available = new Set(data.available.map(id => id.toLowerCase()))
            const removed = ids.filter(id => !available.has(id.toLowerCase()))

            await Promise.all(removed.map(remove))

            if (removed.length) {
                toast.success(tc('Artık yayında olmayan :count video cihazınızdan kaldırıldı', removed.length))
            }
        } catch {
            // Kontrol edilemezse bir sonraki ziyarette tekrar denenir
        }
    })

    // ---- Silme ----

    const pendingDelete = ref(null)
    const confirmOpen = ref(false)

    const askDelete = item => {
        pendingDelete.value = item
        confirmOpen.value = true
    }

    const destroy = async () => {
        const items = pendingDelete.value === 'all' ? [...list.value] : [pendingDelete.value]

        if (items.some(item => item.id === playing.value?.id)) {
            playing.value = null
        }

        await Promise.all(items.map(item => remove(item.id)))
        confirmOpen.value = false
        toast.success(items.length > 1 ? t('Tüm indirilenler silindi') : t('İndirilen video silindi'))
    }

    // Bu sayfadayken biten indirme listeye eklenince kısa süre vurgulanır
    const justDownloaded = item => Date.now() - new Date(item.downloadedAt) < 10_000

    const downloadedAgo = iso => {
        const days = Math.floor((Date.now() - new Date(iso)) / 86_400_000)
        if (days === 0) return t('Bugün indirildi')
        if (days === 1) return t('Dün indirildi')
        return tc(':count gün önce indirildi', days)
    }
</script>

<template>
<AppLayout :head-title="$t('İndirilenler')" :card="false" class="px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-5xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ $t('İndirilenler') }}</h1>
            <Button v-if="list.length > 1" variant="ghost" @click="askDelete('all')">
                <Trash2 class="size-4"/>
                {{ $t('Tümünü sil') }}
            </Button>
        </div>

        <!-- Çevrimdışı uyarısı -->
        <Transition name="reveal">
            <div v-if="!online" class="mt-4 flex items-center gap-3 rounded-2xl bg-muted px-4 py-3 text-sm">
                <WifiOff class="size-5 shrink-0 text-fg-muted"/>
                <p>{{ $t('İnternet bağlantınız yok. İndirdiğiniz videoları izlemeye devam edebilirsiniz.') }}</p>
            </div>
        </Transition>

        <NoContent v-if="!offlineSupported"
                   :icon="Download"
                   :title="$t('Tarayıcınız indirmeyi desteklemiyor')"
                   :description="$t('Videoları internetsiz izlemek için güncel bir Chrome, Edge, Firefox ya da Safari kullanın.')"/>

        <template v-else>
            <!-- Oynatıcı -->
            <Transition name="reveal">
            <section v-if="playing" class="mt-6" :aria-label="$t('Oynatılan video')">
                <div class="-mx-4 sm:mx-0">
                    <OfflinePlayer :key="playing.id" :download="playing"/>
                </div>
                <div class="mt-3 flex items-start justify-between gap-4">
                    <!-- Başka videoya geçince başlık yumuşakça değişir -->
                    <div :key="playing.id" class="animate-fade-in min-w-0">
                        <h2 class="text-lg leading-snug font-bold sm:text-xl">{{ playing.title }}</h2>
                        <p v-if="playing.channel" class="mt-1 text-sm text-fg-muted">{{ playing.channel.name }}</p>
                    </div>
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Oynatıcıyı kapat')" @click="playing = null">
                        <X class="size-5"/>
                    </Button>
                </div>
            </section>
            </Transition>

            <!-- Süren indirmeler -->
            <section v-if="activeList.length" class="mt-8" aria-labelledby="active-downloads">
                <h2 id="active-downloads" class="mb-3 text-lg font-semibold">{{ $t('İndiriliyor') }}</h2>
                <!-- Biten ya da iptal edilen indirme kayarak söner -->
                <TransitionGroup tag="ul" name="row" class="relative space-y-2">
                    <li v-for="item in activeList" :key="item.id" class="flex items-center gap-3 rounded-2xl border border-line p-2 sm:gap-4">
                        <img :src="item.thumbnail" alt="" class="aspect-video w-28 shrink-0 rounded-lg bg-muted object-cover sm:w-36">
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-1 font-semibold">{{ item.title }}</p>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted" role="progressbar"
                                 :aria-valuenow="Math.round(item.progress * 100)" aria-valuemin="0" aria-valuemax="100">
                                <!-- Kayan çizgiler indirmenin sürdüğünü gösterir -->
                                <div class="progress-stripes h-full rounded-full bg-accent transition-[width]" :style="{width: `${item.progress * 100}%`}"></div>
                            </div>
                            <p class="mt-1.5 text-xs text-fg-muted tabular-nums">{{ item.quality }}p · %{{ Math.round(item.progress * 100) }}</p>
                        </div>
                        <Button variant="ghost" size="icon-sm" :aria-label="$t('İndirmeyi iptal et')" :title="$t('İndirmeyi iptal et')"
                                @click="cancel(item.id)">
                            <X class="size-5"/>
                        </Button>
                    </li>
                </TransitionGroup>
            </section>

            <NoContent v-if="list.length === 0 && activeList.length === 0"
                       :icon="Download"
                       :title="$t('Henüz indirilen video yok')"
                       :description="$t('Video sayfasındaki “İndir” butonuyla videoları bu tarayıcıya kaydedin, internet olmadan da izleyin.')"
                       :link="online ? {text: $t('Videolara göz at'), href: route('home')} : null"/>

            <!-- İndirilen videolar -->
            <section v-if="list.length" class="mt-8" aria-labelledby="downloaded">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="downloaded" class="text-lg font-semibold">
                    <span class="inline-flex overflow-hidden tabular-nums">
                        <Transition name="count" mode="out-in"><span :key="list.length">{{ list.length }}</span></Transition>
                    </span>
                    {{ $tc('video', list.length) }}
                </h2>
                    <p class="flex items-center gap-1.5 text-sm text-fg-muted">
                        <HardDrive class="size-4"/>
                        {{ $t(':size kullanılıyor', {size: formatBytes(totalBytes)}) }}
                        <template v-if="quota"> · {{ $t(':size sınır', {size: formatBytes(quota)}) }}</template>
                    </p>
                </div>

                <!-- Silinen video kayarak söner; yeni biten indirme kısa süre vurgulanır -->
                <TransitionGroup tag="ul" name="row" class="stagger relative space-y-1">
                    <li v-for="item in list" :key="item.id" :class="justDownloaded(item) && 'animate-highlight rounded-2xl'">
                        <article class="group relative -mx-2 flex gap-3 rounded-2xl p-2 transition-colors hover:bg-muted/60 sm:gap-4"
                                 :class="playing?.id === item.id && 'bg-muted/60'">
                            <button type="button" class="relative w-40 shrink-0 overflow-hidden rounded-xl bg-muted sm:w-52"
                                    :aria-label="`${item.title} videosunu oynat`" @click="play(item)">
                                <img :src="item.thumbnail" alt="" class="aspect-video w-full object-cover">
                                <span class="absolute inset-0 flex items-center justify-center bg-black/40 text-white opacity-0 transition-opacity group-hover:opacity-100">
                                    <Play class="size-8 fill-current"/>
                                </span>
                                <span v-if="item.duration"
                                      class="absolute right-1.5 bottom-1.5 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
                                    {{ formatDuration(item.duration) }}
                                </span>
                            </button>

                            <div class="min-w-0 flex-1 pt-0.5 pr-9">
                                <h3 class="line-clamp-2 leading-snug font-semibold">
                                    <button type="button" class="text-left hover:text-fg-muted" @click="play(item)">{{ item.title }}</button>
                                </h3>
                                <p v-if="item.channel" class="mt-1 text-xs text-fg-muted sm:text-sm">
                                    <Link v-if="online" :href="route('channel.home', {identifier: item.channel.identifier})" class="hover:text-fg">
                                        {{ item.channel.name }}
                                    </Link>
                                    <template v-else>{{ item.channel.name }}</template>
                                </p>
                                <p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-fg-subtle">
                                    <span class="rounded bg-muted px-1.5 py-0.5 font-semibold text-fg-muted">{{ item.quality }}p</span>
                                    <span>{{ formatBytes(item.size) }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ downloadedAgo(item.downloadedAt) }}</span>
                                </p>
                            </div>

                            <Button variant="ghost" size="icon-sm"
                                    class="absolute top-2 right-2 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                                    :aria-label="`${item.title} videosunu cihazdan sil`"
                                    title="Cihazdan sil"
                                    @click="askDelete(item)">
                                <Trash2 class="size-4"/>
                            </Button>
                        </article>
                    </li>
                </TransitionGroup>

                <p class="mt-6 text-xs leading-relaxed text-fg-subtle">
                    {{ $t('İndirilen videolar yalnızca bu tarayıcıda saklanır. Çıkış yaptığınızda ya da tarayıcı verilerini temizlediğinizde silinir.') }}
                    
                </p>
            </section>
        </template>
    </div>

    <ConfirmDialog v-model:open="confirmOpen"
                   :title="pendingDelete === 'all' ? $t('Tüm indirilenler silinsin mi?') : $t('İndirilen video silinsin mi?')"
                   :description="pendingDelete === 'all'
                       ? $t('Bu tarayıcıya indirdiğiniz tüm videolar silinir. İnternet varken yeniden indirebilirsiniz.')
                       : $t('Video bu tarayıcıdan silinir. İnternet varken yeniden indirebilirsiniz.')"
                   @confirm="destroy"/>
</AppLayout>
</template>
