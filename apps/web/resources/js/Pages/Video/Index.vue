<script setup>
    import {computed, onBeforeUnmount, onMounted, ref} from "vue";
    import AppLayout from "@/Layouts/AppLayout.vue";
    import VideoPlayer from "./Partials/VideoPlayer.vue";
    import VideoDetails from "./Partials/VideoDetails.vue";
    import UpNext from "./Partials/UpNext.vue";
    import QueuePanel from "./Partials/QueuePanel.vue";
    import KeyboardShortcutsDialog from "./Partials/KeyboardShortcutsDialog.vue";
    import CommentSection from "./Partials/Comments/CommentSection.vue";
    import {playerPreferences} from "@Composables/usePlayerPreferences.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        video: Object,
        watched: Boolean,
        saved: Boolean,
        comments: Object,
        allVideo: Object,
        // Liste modu (?list=WL | LL | oynatma listesi): sağdaki kuyruk
        queue: Object,
        // Kaldığı yer ya da ?t= (saniye)
        startAt: Number,
        resumed: Boolean,
    })

    const theater = computed(() => playerPreferences.value.theater)

    // Video bitince açılacak: liste modunda listedeki sıradaki, değilse (açıksa) "Sıradaki"lerin ilki
    const next = computed(() => {
        if (props.queue) {
            const item = props.queue.index === null ? props.queue.items[0] : props.queue.items[props.queue.index + 1]

            return item ? {
                ...item,
                from: t(':name listesinde sıradaki', {name: props.queue.title}),
                href: route('view', {v: item.id, list: props.queue.key, ...(props.queue.sort ? {sort: props.queue.sort} : {})}),
            } : null
        }

        const item = props.allVideo.data[0]

        return playerPreferences.value.autoplayNext && item ? {
            ...item,
            channel: item.channel?.name,
            from: t('Sıradaki'),
            href: route('view', {v: item.id}),
        } : null
    })

    // ? = klavye kısayolları
    const shortcutsOpen = ref(false)
    const onKeydown = event => {
        if (event.key === '?' && !event.target.closest?.('input, textarea, select, [contenteditable="true"]')) {
            shortcutsOpen.value = true
        }
    }

    onMounted(() => window.addEventListener('keydown', onKeydown))
    onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
<AppLayout :head-title="video.title" :card="false" class="" hide-sidebar>
    <!-- Başka videoya geçildiğinde tüm alt bileşenlerin durumu sıfırlansın -->
    <!-- Dar ekranda sıra: oynatıcı, açıklama, liste/sıradakiler, yorumlar. Geniş ekranda liste ve
         sıradakiler sağ sütunda; tiyatro modunda oynatıcı iki sütunu da kaplar. -->
    <div :key="video.id"
         class="mx-auto grid grid-cols-1 max-w-[1720px] gap-x-6 pt-2 sm:pt-4 xl:grid-cols-[minmax(0,1fr)_400px] xl:grid-rows-[auto_auto_1fr]">
        <div class="min-w-0 xl:row-start-1"
             :class="theater ? 'xl:col-span-2 xl:flex xl:justify-center xl:rounded-2xl xl:bg-black' : 'xl:col-start-1'">
            <div class="-mx-4 sm:mx-0" :class="theater && 'xl:w-full xl:max-w-[calc((100dvh-9rem)*16/9)]'">
                <VideoPlayer :video="video" :watched="watched" :start-at="startAt" :resumed="resumed" :next="next"/>
            </div>
        </div>

        <div class="min-w-0 xl:col-start-1 xl:row-start-2">
            <VideoDetails :video="video" :saved="saved" @show-shortcuts="shortcutsOpen = true"/>
        </div>

        <aside class="mt-8 min-w-0 space-y-6 xl:col-start-2 xl:mt-0"
               :class="theater ? 'xl:row-span-2 xl:row-start-2 xl:mt-4' : 'xl:row-span-3 xl:row-start-1'">
            <QueuePanel v-if="queue" :queue="queue"/>
            <UpNext :videos="allVideo" :in-queue="!!queue"/>
        </aside>

        <CommentSection class="min-w-0 xl:col-start-1 xl:row-start-3" :comments="comments" :video="video"/>
    </div>

    <KeyboardShortcutsDialog v-model:open="shortcutsOpen"/>
</AppLayout>
</template>
