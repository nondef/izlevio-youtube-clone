<script setup>
    import {computed, nextTick, onMounted, ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {ChevronDown, Play, SkipBack, SkipForward} from "@lucide/vue";
    import WatchProgressBar from "@Components/WatchProgressBar.vue";
    import {formatDuration} from "@Utils/format.js";
    import {markHero} from "@Utils/viewTransition.js";

    // Liste modu: video bir listeden açılınca sağda listenin kuyruğu (YouTube'daki gibi)
    const props = defineProps({
        // {key, sort, title, owner, total, href, index, items: [{id, title, video_thumbnail, duration, channel, watch_progress}]}
        queue: {
            type: Object,
            required: true,
        },
    })

    const open = ref(true)
    const listElement = ref(null)

    const hrefFor = item => route('view', {v: item.id, list: props.queue.key, ...(props.queue.sort ? {sort: props.queue.sort} : {})})

    const previous = computed(() => props.queue.index > 0 ? props.queue.items[props.queue.index - 1] : null)
    const next = computed(() => props.queue.index !== null ? props.queue.items[props.queue.index + 1] : props.queue.items[0])
    const position = computed(() => props.queue.index !== null ? `${props.queue.index + 1} / ${props.queue.total}` : `${props.queue.total} video`)

    // Oynayan video listenin görünen kısmına kaydırılır (sayfa kaymaz)
    onMounted(async () => {
        await nextTick()
        const current = listElement.value?.querySelector('[aria-current="true"]')
        if (current) {
            listElement.value.scrollTop = current.offsetTop - listElement.value.offsetTop - 8
        }
    })
</script>

<template>
<section class="overflow-hidden rounded-2xl border border-line bg-surface shadow-card" aria-labelledby="queue-title">
    <header class="flex items-start gap-2 border-b border-line bg-muted/50 px-4 py-3">
        <div class="min-w-0 flex-1">
            <h2 id="queue-title" class="truncate font-bold">
                <Link :href="queue.href" class="hover:underline">{{ queue.title }}</Link>
            </h2>
            <p class="mt-0.5 truncate text-xs text-fg-muted">
                {{ queue.owner }} · <span class="tabular-nums">{{ position }}</span>
            </p>
        </div>

        <div class="flex shrink-0 items-center">
            <Link v-if="previous" :href="hrefFor(previous)" class="flex size-8 items-center justify-center rounded-full hover:bg-muted"
                  :aria-label="$t('Önceki video')" :title="$t('Önceki video')">
                <SkipBack class="size-4"/>
            </Link>
            <Link v-if="next" :href="hrefFor(next)" class="flex size-8 items-center justify-center rounded-full hover:bg-muted"
                  :aria-label="$t('Sonraki video')" :title="$t('Sonraki video (Shift+N)')">
                <SkipForward class="size-4"/>
            </Link>
            <button type="button" class="flex size-8 items-center justify-center rounded-full hover:bg-muted"
                    :aria-expanded="open" :aria-label="open ? $t('Listeyi daralt') : $t('Listeyi genişlet')" @click="open = !open">
                <ChevronDown class="size-5 transition-transform" :class="open && 'rotate-180'"/>
            </button>
        </div>
    </header>

    <Transition name="reveal">
    <ol v-show="open" ref="listElement" class="max-h-[28rem] overflow-y-auto py-1">
        <li v-for="(item, index) in queue.items" :key="item.id">
            <Link :href="hrefFor(item)" :aria-current="index === queue.index ? 'true' : undefined" data-hero-scope @click.capture="markHero"
                  class="group flex items-center gap-2 px-2 py-1.5 transition-colors hover:bg-muted"
                  :class="index === queue.index && 'bg-accent-soft hover:bg-accent-soft'">
                <span class="flex w-5 shrink-0 justify-center text-xs text-fg-subtle tabular-nums">
                    <Play v-if="index === queue.index" class="size-3.5 fill-current text-accent" :aria-label="$t('Oynatılıyor')"/>
                    <template v-else>{{ index + 1 }}</template>
                </span>
                <span class="relative w-24 shrink-0 overflow-hidden rounded-lg bg-muted" data-hero>
                    <img :src="item.video_thumbnail" alt="" loading="lazy" class="aspect-video w-full object-cover">
                    <span v-if="item.duration"
                          class="absolute right-1 bottom-1 rounded bg-black/80 px-1 text-[10px] font-semibold text-white tabular-nums">
                        {{ formatDuration(item.duration) }}
                    </span>
                    <WatchProgressBar :progress="item.watch_progress"/>
                </span>
                <span class="min-w-0">
                    <span class="line-clamp-2 text-sm leading-snug font-semibold">{{ item.title }}</span>
                    <span class="mt-0.5 block truncate text-xs text-fg-muted">{{ item.channel }}</span>
                </span>
            </Link>
        </li>
    </ol>
    </Transition>

    <p v-if="open && queue.total > queue.items.length" class="border-t border-line px-4 py-2 text-xs text-fg-muted">
        {{ $tc('İlk :count video gösteriliyor.', queue.items.length) }}
        <Link :href="queue.href" class="font-medium text-fg hover:underline">{{ $t('Tümü') }}</Link>
    </p>
</section>
</template>
