<script setup>
    import {computed, ref} from "vue";
    import {ThumbsDown, ThumbsUp} from "@lucide/vue";
    import {useAuthPrompt} from "@Composables/useAuthPrompt.js";
    import {formatCompactNumber} from "@Utils/format.js";
    import {useToast} from "@Composables/useToast.js";

    const props = defineProps({
        entityId: {
            type: String,
            required: true,
        },
        // {up_votes_count, down_votes_count, user_vote}
        summary: {
            type: Object,
            required: true,
        },
        // 'pill': video altındaki büyük buton, 'inline': yorumlardaki küçük butonlar
        variant: {
            type: String,
            default: 'inline',
        },
    })

    const {requireAuth} = useAuthPrompt()
    const toast = useToast()

    const up = ref(props.summary.up_votes_count ?? 0)
    const down = ref(props.summary.down_votes_count ?? 0)
    const userVote = ref(props.summary.user_vote?.type ?? null)
    const processing = ref(false)
    // Son verilen oy: ikon bir kez canlanır (bkz. app.css .animate-like)
    const pulse = ref(null)

    const vote = async type => {
        if (!requireAuth() || processing.value) {
            return
        }

        processing.value = true

        try {
            const {data} = await axios.post(route('votes.store', {entityId: props.entityId, type}))
            up.value = data.up_votes_count
            down.value = data.down_votes_count
            userVote.value = data.user_vote?.type ?? null
            // Oy verildiyse (geri alındıysa değil) küçük bir kutlama
            pulse.value = userVote.value === type ? type : null
        } catch (error) {
            toast.error(error)
        } finally {
            processing.value = false
        }
    }

    const isPill = computed(() => props.variant === 'pill')
</script>

<template>
<div :class="isPill ? 'inline-flex h-10 shrink-0 items-center rounded-full bg-muted' : 'inline-flex items-center gap-1'">
    <button type="button" @click="vote('up')" :aria-pressed="userVote === 'up'"
            :aria-label="$t('Beğen (:count)', {count: up})"
            :class="isPill
                ? 'h-full gap-2 rounded-l-full pr-3 pl-4 hover:bg-muted-strong'
                : 'h-8 gap-1.5 rounded-full px-2 text-fg-muted hover:bg-muted hover:text-fg'"
            class="inline-flex items-center text-sm font-medium transition-colors">
        <span class="relative inline-flex">
            <ThumbsUp :class="[isPill ? 'size-5' : 'size-4', userVote === 'up' && 'fill-current', pulse === 'up' && 'animate-like']"
                      @animationend="pulse = null"/>
            <span v-if="pulse === 'up'" aria-hidden="true"
                  class="animate-burst pointer-events-none absolute -inset-2 rounded-full border-2 border-accent"></span>
        </span>
        <!-- Sayı değişince aşağıdan kayarak gelir -->
        <span v-if="up > 0 || isPill" class="inline-flex overflow-hidden tabular-nums">
            <Transition name="count" mode="out-in">
                <span :key="up">{{ formatCompactNumber(up) }}</span>
            </Transition>
        </span>
    </button>

    <span v-if="isPill" class="h-6 w-px bg-line" aria-hidden="true"></span>

    <button type="button" @click="vote('down')" :aria-pressed="userVote === 'down'"
            :aria-label="$t('Beğenme (:count)', {count: down})"
            :class="isPill
                ? 'h-full rounded-r-full pr-4 pl-3 hover:bg-muted-strong'
                : 'h-8 rounded-full px-2 text-fg-muted hover:bg-muted hover:text-fg'"
            class="inline-flex items-center text-sm font-medium transition-colors">
        <ThumbsDown :class="[isPill ? 'size-5' : 'size-4', userVote === 'down' && 'fill-current', pulse === 'down' && 'animate-dislike']"
                    @animationend="pulse = null"/>
    </button>
</div>
</template>
