<script setup>
    import {computed} from "vue";

    // Arama sonuçlarında aranan kelimeler vurgulanır (büyük/küçük harf ve Türkçe İ/ı duyarsız)
    const props = defineProps({
        text: {
            type: String,
            default: '',
        },
        query: String,
    })

    const escape = value => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

    const parts = computed(() => {
        const terms = (props.query ?? '').split(/\s+/).filter(term => term.length > 1)

        if (!terms.length) {
            return [{text: props.text}]
        }

        const lower = props.text.toLocaleLowerCase('tr')
        const pattern = new RegExp(terms.map(term => escape(term.toLocaleLowerCase('tr'))).join('|'), 'g')
        const parts = []
        let last = 0

        // Eşleşme küçük harfli kopyada aranır, metin aslından kesilir (uzunluklar korunur)
        for (const match of lower.matchAll(pattern)) {
            parts.push({text: props.text.slice(last, match.index)}, {text: props.text.slice(match.index, match.index + match[0].length), match: true})
            last = match.index + match[0].length
        }

        parts.push({text: props.text.slice(last)})

        return parts.filter(part => part.text)
    })
</script>

<template>
<template v-for="(part, index) in parts" :key="index">
    <mark v-if="part.match" class="rounded-sm bg-accent-soft text-inherit">{{ part.text }}</mark>
    <template v-else>{{ part.text }}</template>
</template>
</template>
