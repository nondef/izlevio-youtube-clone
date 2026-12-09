<script setup>
    import {Link} from "@inertiajs/vue3";
    import {X} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import WatchProgressBar from "@Components/WatchProgressBar.vue";
    import {useCompactNumber} from "@Composables/useCompactNumber.js";
    import {useFormattedDuration} from "@Composables/useFormattedDuration.js";
    import {markHero} from "@Composables/useViewTransition.js";

    defineProps({
        video: Object,
        position: Number,
        watched: Boolean,
        removeLabel: String,
        // Liste modunda açan adres (verilmezse yalnızca video)
        href: String,
    })

    const emit = defineEmits(['remove'])
</script>

<template>
<article class="group relative -mx-2 flex items-center gap-2 rounded-2xl p-2 transition-colors hover:bg-muted/60 sm:gap-3" data-hero-scope>
    <span class="hidden w-6 shrink-0 text-center text-sm text-fg-subtle tabular-nums sm:block">{{ position }}</span>

    <Link :href="href ?? route('view', {v: video.id})"
          class="relative w-40 shrink-0 self-start overflow-hidden rounded-xl bg-muted sm:w-44"
          tabindex="-1" aria-hidden="true" data-hero @click.capture="markHero">
        <img :src="video.video_thumbnail" loading="lazy" alt="" class="aspect-video w-full object-cover">
        <span v-if="watched"
              class="absolute top-1.5 left-1.5 rounded-md bg-black/80 px-1.5 py-0.5 text-[11px] font-semibold text-white">
            İzlendi
        </span>
        <span v-if="video.duration"
              class="absolute right-1.5 bottom-1.5 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white tabular-nums">
            {{ useFormattedDuration(video.duration) }}
        </span>
        <!-- Konum bilinmiyorsa (eski kayıtlar) izlenen video dolu çubukla gösterilir -->
        <WatchProgressBar :progress="video.watch_progress ?? (watched ? 1 : 0)"/>
    </Link>

    <div class="min-w-0 flex-1 self-start pt-0.5" :class="removeLabel && 'pr-9'">
        <h3 class="line-clamp-2 leading-snug font-semibold">
            <Link :href="href ?? route('view', {v: video.id})" class="hover:text-fg-muted" @click.capture="markHero">{{ video.title }}</Link>
        </h3>
        <p class="mt-1 text-xs text-fg-muted sm:text-sm">
            <Link v-if="video.channel"
                  :href="route('channel.home', {identifier: video.channel.identifier})"
                  class="hover:text-fg">
                {{ video.channel.name }}
            </Link>
            <span aria-hidden="true"> · </span>
            {{ useCompactNumber(video.view_count) }} görüntülenme
            <span aria-hidden="true"> · </span>
            {{ video.video_created_at }}
        </p>
    </div>

    <!-- Kaldırma etiketi verilmezse (başkasının listesi) buton gösterilmez -->
    <Button v-if="removeLabel" variant="ghost" size="icon-sm"
            class="absolute top-2 right-2 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
            :aria-label="`${video.title}: ${removeLabel}`"
            :title="removeLabel"
            @click="emit('remove')">
        <X class="size-5"/>
    </Button>
</article>
</template>
