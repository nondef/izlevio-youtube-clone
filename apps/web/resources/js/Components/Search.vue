<script setup>
    import {computed, ref, watch} from "vue";
    import {router} from "@inertiajs/vue3";
    import {useEventListener} from "@vueuse/core";
    import {ArrowRight, Clapperboard, Loader2, Search, Tv} from "@lucide/vue";
    import {
        DialogContent,
        DialogDescription,
        DialogOverlay,
        DialogPortal,
        DialogRoot,
        DialogTitle,
        ListboxContent,
        ListboxFilter,
        ListboxGroup,
        ListboxGroupLabel,
        ListboxItem,
        ListboxRoot,
        VisuallyHidden,
    } from "reka-ui";

    const open = ref(false)
    const search = ref('')
    const results = ref({channels: [], videos: []})
    const loading = ref(false)

    useEventListener(window, 'keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault()
            open.value = true
        }
    })

    watch(search, (value, _, onCleanup) => {
        if (!value.trim()) {
            results.value = {channels: [], videos: []}
            loading.value = false
            return
        }

        loading.value = true
        const controller = new AbortController()
        const timeout = setTimeout(async () => {
            try {
                const {data} = await axios.get(route('search'), {
                    params: {q: value.toLowerCase()},
                    signal: controller.signal,
                })
                results.value = {channels: data.channels ?? [], videos: data.videos ?? []}
                loading.value = false
            } catch (e) {
                if (!axios.isCancel(e)) loading.value = false
            }
        }, 300)

        onCleanup(() => {
            clearTimeout(timeout)
            controller.abort()
        })
    })

    watch(open, value => {
        if (!value) search.value = ''
    })

    const hasResults = computed(() => results.value.channels.length + results.value.videos.length > 0)

    const go = url => {
        open.value = false
        router.visit(url)
    }

    // Tüm sonuçlar sayfası; listede seçili öğe yokken Enter da buraya gider
    const resultsUrl = computed(() => route('search.results', {q: search.value.trim()}))
    const highlighted = ref(null)

    const onEnter = event => {
        if (!highlighted.value && search.value.trim()) {
            event.preventDefault()
            go(resultsUrl.value)
        }
    }
</script>

<template>
<DialogRoot v-model:open="open">
    <!-- Dar ekranda yalnızca ikon, geniş ekranda arama kutusu görünümü -->
    <button type="button" :aria-label="$t('Ara')" @click="open = true"
            class="inline-flex size-10 items-center justify-center rounded-full text-fg hover:bg-muted md:hidden">
        <Search class="size-5"/>
    </button>
    <button type="button" @click="open = true"
            class="hidden h-10 w-full max-w-xl items-center gap-3 rounded-full border border-line bg-surface shadow-card pr-2 pl-4 text-sm text-fg-subtle transition-colors hover:border-muted-strong md:flex">
        <Search class="size-4 shrink-0"/>
        <span class="flex-1 text-left">{{ $t('Kanal veya video ara') }}</span>
        <kbd class="rounded-md border border-line bg-muted px-1.5 py-0.5 font-sans text-[11px] font-medium text-fg-muted">
            Ctrl K
        </kbd>
    </button>

    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay backdrop-blur-sm data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-[12vh] left-1/2 z-50 w-[calc(100%-2rem)] max-w-xl -translate-x-1/2 overflow-hidden data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out rounded-2xl border border-line bg-surface-raised shadow-pop">
            <VisuallyHidden>
                <DialogTitle>{{ $t('Arama') }}</DialogTitle>
                <DialogDescription>{{ $t('Kanallar ve videolar arasında arama yapın') }}</DialogDescription>
            </VisuallyHidden>

            <ListboxRoot highlight-on-hover @update:model-value="item => item && go(item)"
                         @highlight="payload => highlighted = payload?.value ?? null">
                <div class="flex items-center gap-3 border-b border-line px-4">
                    <Loader2 v-if="loading" class="size-5 shrink-0 animate-spin text-fg-subtle"/>
                    <Search v-else class="size-5 shrink-0 text-fg-subtle"/>
                    <ListboxFilter v-model="search" auto-focus @keydown.enter="onEnter"
                                   :placeholder="$t('Kanal veya video ara...')"
                                   class="h-14 w-full border-0 bg-transparent p-0 text-base text-fg placeholder:text-fg-subtle focus:ring-0 focus-visible:outline-none"/>
                </div>

                <ListboxContent class="max-h-[60vh] overflow-y-auto p-2 scrollbar-thin">
                    <div v-if="!search.trim()" class="px-6 py-12 text-center">
                        <Search class="mx-auto size-6 text-fg-subtle"/>
                        <p class="mt-3 font-medium">{{ $t('Kanalları ve videoları arayın') }}</p>
                        <p class="mt-1 text-sm text-fg-muted">{{ $t('Yazmaya başlayın, sonuçlar anında gelsin.') }}</p>
                    </div>

                    <template v-else>
                        <ListboxItem :value="resultsUrl"
                                     class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-sm data-highlighted:bg-muted">
                            <Search class="size-4 text-fg-subtle"/>
                            <span class="min-w-0 flex-1 truncate">{{ $t('“:query” için tüm sonuçlar', {query: search.trim()}) }}</span>
                            <ArrowRight class="size-4 text-fg-subtle"/>
                        </ListboxItem>

                        <p v-if="!loading && !hasResults" class="px-3 pt-3 pb-1 text-xs text-fg-subtle">{{ $t('Hızlı öneri yok; tüm sonuçlarda filtrelerle arayabilirsiniz.') }}</p>

                        <ListboxGroup v-if="results.channels.length">
                            <ListboxGroupLabel class="px-3 pt-2 pb-1 text-xs font-semibold tracking-wide text-fg-subtle uppercase">
                                {{ $t('Kanallar') }}
                            </ListboxGroupLabel>
                            <ListboxItem v-for="channel in results.channels" :key="channel.id"
                                         :value="route('channel.home', {identifier: channel.identifier})"
                                         class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-sm data-highlighted:bg-muted">
                                <Tv class="size-4 text-fg-subtle"/>
                                {{ channel.name }}
                            </ListboxItem>
                        </ListboxGroup>

                        <ListboxGroup v-if="results.videos.length" class="mt-1">
                            <ListboxGroupLabel class="px-3 pt-2 pb-1 text-xs font-semibold tracking-wide text-fg-subtle uppercase">
                                {{ $t('Videolar') }}
                            </ListboxGroupLabel>
                            <ListboxItem v-for="video in results.videos" :key="video.id"
                                         :value="route('view', {v: video.id})"
                                         class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-sm data-highlighted:bg-muted">
                                <Clapperboard class="size-4 text-fg-subtle"/>
                                {{ video.title }}
                            </ListboxItem>
                        </ListboxGroup>
                    </template>
                </ListboxContent>
            </ListboxRoot>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
