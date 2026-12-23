<script setup>
    import {ref} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {useElementSize, useScroll} from "@vueuse/core";
    import {ChevronLeft, ChevronRight} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";

    // Yatay kaydırılan raf: başlık, "Tümünü göster" ve masaüstünde kaydırma okları
    defineProps({
        title: String,
        icon: [Object, Function],
        // "Tümünü göster" bağlantısı
        href: String,
        count: Number,
        empty: Boolean,
        emptyText: String,
    })

    const track = ref(null)
    const {x, arrivedState} = useScroll(track, {behavior: 'smooth'})
    const {width} = useElementSize(track)

    const scrollBy = direction => x.value += direction * width.value * 0.8
</script>

<template>
<!-- Raf, kaydırılıp ekrana girerken belirir (app.css .reveal-on-scroll) -->
<section class="reveal-on-scroll border-t border-line pt-6">
    <div class="mb-4 flex items-center justify-between gap-3">
        <h2 class="flex min-w-0 items-center gap-2.5 text-xl font-bold tracking-tight">
            <component :is="icon" v-if="icon" class="size-5 shrink-0 text-fg-muted"/>
            <Link v-if="href" :href="href" class="truncate hover:text-fg-muted">{{ title }}</Link>
            <span v-else class="truncate">{{ title }}</span>
            <span v-if="count" class="text-base font-medium text-fg-subtle tabular-nums">{{ count }}</span>
        </h2>

        <div class="flex shrink-0 items-center gap-1">
            <Button v-if="href" :href="href" variant="outline" size="sm">{{ $t('Tümünü göster') }}</Button>
            <template v-if="!empty">
                <Button variant="ghost" size="icon-sm" class="max-md:hidden" :aria-label="$t('Geri kaydır')"
                        :disabled="arrivedState.left" @click="scrollBy(-1)">
                    <ChevronLeft class="size-5"/>
                </Button>
                <Button variant="ghost" size="icon-sm" class="max-md:hidden" :aria-label="$t('İleri kaydır')"
                        :disabled="arrivedState.right" @click="scrollBy(1)">
                    <ChevronRight class="size-5"/>
                </Button>
            </template>
        </div>
    </div>

    <p v-if="empty" class="rounded-2xl bg-muted/60 px-4 py-6 text-center text-sm text-fg-muted">{{ emptyText }}</p>

    <div v-else ref="track"
         class="stagger -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:scroll-px-0 sm:px-0">
        <slot/>
    </div>
</section>
</template>
