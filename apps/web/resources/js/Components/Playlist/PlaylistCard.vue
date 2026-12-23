<script setup>
    import {Link} from "@inertiajs/vue3";
    import {Globe, ListVideo, Lock, Play} from "@lucide/vue";

    defineProps({
        // {title, videos_count, thumbnail, href, updated_at?}
        playlist: Object,
        // Görsel yokken gösterilecek ikon
        icon: {
            type: [Object, Function],
            default: () => ListVideo,
        },
    })
</script>

<template>
<article class="group">
    <Link :href="playlist.href" class="block" tabindex="-1" aria-hidden="true">
        <!-- Arkadaki katmanlar listenin birden çok video içerdiğini anlatır -->
        <div class="relative pt-2">
            <!-- Üzerine gelince katmanlar yelpaze gibi açılır -->
            <div class="absolute inset-x-6 top-0 h-2 rounded-t-xl bg-muted-strong/70 transition-transform duration-300 ease-out group-hover:-translate-y-1.5 group-hover:-rotate-2"></div>
            <div class="absolute inset-x-3 top-1 h-2 rounded-t-xl bg-muted-strong transition-transform duration-300 ease-out group-hover:-translate-y-0.5 group-hover:rotate-1"></div>

            <div class="relative overflow-hidden rounded-xl bg-muted">
                <img v-if="playlist.thumbnail" :src="playlist.thumbnail" loading="lazy" alt=""
                     class="aspect-video w-full object-cover transition duration-300 group-hover:scale-[1.03]">
                <div v-else class="flex aspect-video items-center justify-center text-fg-subtle">
                    <component :is="icon" class="size-10"/>
                </div>

                <span class="absolute right-2 bottom-2 flex items-center gap-1 rounded-md bg-black/80 px-1.5 py-0.5 text-xs font-semibold text-white">
                    <ListVideo class="size-3.5"/>
                    {{ $tc(':count video', playlist.videos_count) }}
                </span>

                <span class="absolute inset-0 flex items-center justify-center gap-2 bg-black/60 text-sm font-semibold text-white opacity-0 transition-opacity group-hover:opacity-100">
                    <Play class="size-4 fill-current"/>
                    {{ $t('Listeyi aç') }}
                </span>
            </div>
        </div>
    </Link>

    <h3 class="mt-3 line-clamp-2 leading-snug font-semibold">
        <Link :href="playlist.href" class="hover:text-fg-muted">{{ playlist.title }}</Link>
    </h3>
    <p class="mt-1 flex items-center gap-1.5 text-sm text-fg-muted">
        <Globe v-if="playlist.is_public" class="size-3.5 shrink-0"/>
        <Lock v-else class="size-3.5 shrink-0"/>
        <span class="truncate">
            {{ playlist.is_public ? $t('Herkese açık') : $t('Gizli') }}<template v-if="playlist.updated_at"> · {{ $t(':date güncellendi', {date: playlist.updated_at}) }}</template>
        </span>
    </p>
</article>
</template>
