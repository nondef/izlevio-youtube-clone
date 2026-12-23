<script setup>
    import {computed} from "vue";
    import {Link} from "@inertiajs/vue3";
    import {seekTo} from "@Composables/usePlayerControl.js";

    /**
     * Video açıklaması ve yorumlar: "1:23" gibi zamanlar oynatıcıyı o ana götürür,
     * "@kanaladi" kanal sayfasına bağlanır. Geri kalan metin olduğu gibi gösterilir.
     */
    const props = defineProps({
        text: {
            type: String,
            default: '',
        },
        // Videonun süresini aşan zamanlar düz metin kalır
        duration: Number,
        // Oynatıcı olmayan sayfalarda (ör. Stüdyo) zamanlar videoyu o anda açan bağlantı olur
        videoId: String,
    })

    // Zaman: 1:23, 01:02:03 · Bahsetme: kanal adresiyle aynı karakterler (routes/web.php)
    const TOKENS = /\b(?:(\d{1,2}):)?(\d{1,2}):([0-5]\d)\b|(?<![\w@])@([A-Za-z0-9_-]{3,})/g

    const parts = computed(() => {
        const parts = []
        let last = 0

        for (const match of props.text.matchAll(TOKENS)) {
            let part

            if (match[4]) {
                part = {text: match[0], identifier: match[4]}
            } else {
                const seconds = Number(match[1] ?? 0) * 3600 + Number(match[2]) * 60 + Number(match[3])
                if (props.duration && seconds > props.duration) continue
                part = {text: match[0], seconds}
            }

            parts.push({text: props.text.slice(last, match.index)}, part)
            last = match.index + match[0].length
        }

        parts.push({text: props.text.slice(last)})

        return parts.filter(part => part.text)
    })
</script>

<template>
<template v-for="(part, index) in parts" :key="index">
    <Link v-if="part.seconds !== undefined && videoId" :href="route('view', {v: videoId, t: part.seconds})"
          class="font-medium text-accent hover:underline" @click.stop>{{ part.text }}</Link>
    <button v-else-if="part.seconds !== undefined" type="button"
            class="font-medium text-accent hover:underline"
            :aria-label="$t('Videoda :time anına git', {time: part.text})"
            @click.stop="seekTo(part.seconds)">{{ part.text }}</button>
    <Link v-else-if="part.identifier" :href="route('channel.home', {identifier: part.identifier})"
          class="font-medium text-accent hover:underline" @click.stop>{{ part.text }}</Link>
    <template v-else>{{ part.text }}</template>
</template>
</template>
