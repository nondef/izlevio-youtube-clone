<script setup>
import { ref, useId } from "vue";
import { X } from "@lucide/vue";

// Etiket kutusu: Enter ya da virgül ekler, kutu boşken Backspace sonuncuyu siler

const props = defineProps({
    label: String,
    hint: String,
    error: String,
    max: {
        type: Number,
        default: 15
    },
    maxLength: {
        type: Number,
        default: 30
    }
})

const model = defineModel({ type: Array, default: () => [] })
const draft = ref('')
const id = useId()

const normalize = value => value.trim().replace(/^#+/, '').replace(/\s+/g, ' ').slice(0, props.maxLength)
const same = (a, b) => a.toLocaleLowerCase('tr') === b.toLocaleLowerCase('tr')
const remove = index => model.value = model.value.filter((_,i) => i !== index)

function add() {
    const next = [...model.value]

    for (const tag of draft.value.split(',').map(normalize).filter(Boolean)) {
        if (next.length >= props.max) {
            break
        }

        if (!next.some(existing => same(existing, tag))) {
            next.push(tag)
        }
    }

    model.value = next
    draft.value = ''
}

function onKeydown(event) {
    if (event.key === 'Enter' || event.key === ',') {
        event.preventDefault()
        add()
    } else if (event.key === 'Backspace' && !draft.value && model.value.length) {
        remove(model.value.length - 1)
    }

}
</script>

<template>
    <div>
        <div class="mb-1.5 flex items-baseline justify-between gap-3">
            <label :for="id" class="text-sm font-medium">{{ label }}</label>
            <span class="text-xs text-fg-subtle tabular-nums">{{ model.length }}/{{ max }}</span>
        </div>

        <div class="flex min-h-11 flex-wrap items-center gap-1.5 rounded-xl border border-line bg-canvas px-2 py-1.5 transition-[border-color,box-shadow] focus-within:border-accent focus-within:ring-3 focus-within:ring-accent/15"
             :class="error && 'border-red-500'">
        <span v-for="(tag, index) in model" :key="tag"
              class="flex h-7 items-center gap-1 rounded-lg bg-muted pr-1 pl-2.5 text-sm">
            {{ tag }}
            <button type="button" class="flex size-5 items-center justify-center rounded-md hover:bg-muted-strong"
                    :aria-label="$t(':tag etiketini kaldır', {tag})" @click="remove(index)">
                <X class="size-3.5"/>
            </button>
        </span>

            <input :id="id" v-model="draft" :maxlength="maxLength" :disabled="model.length >= max"
                   :placeholder="model.length ? '' : $t('Etiket yazıp Enter’a basın')"
                   :aria-invalid="!!error || undefined"
                   class="h-7 min-w-32 flex-1 border-0 bg-transparent px-1.5 text-sm text-fg placeholder:text-fg-subtle focus:ring-0"
                   @keydown="onKeydown" @blur="add">
        </div>

        <Transition name="reveal" mode="out-in">
            <p v-if="error" key="error" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
            <p v-else-if="hint" key="hint" class="mt-1.5 text-xs text-fg-muted">{{ hint }}</p>
        </Transition>
    </div>
</template>
