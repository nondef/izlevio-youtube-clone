<script setup>
    import {computed, nextTick, onMounted, ref, useId} from "vue";
    import {usePage} from "@inertiajs/vue3";
    import Avatar from "@Components/ui/Avatar.vue";
    import Button from "@Components/ui/Button.vue";
    import {useAuthPrompt} from "@Composables/useAuthPrompt.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        // async (text) => void; hata fırlatırsa metin korunur
        submit: {
            type: Function,
            required: true,
        },
        placeholder: {
            type: String,
            default: () => t('Yorum ekleyin...'),
        },
        submitLabel: {
            type: String,
            default: () => t('Yorum yap'),
        },
        initialText: {
            type: String,
            default: '',
        },
        autofocus: Boolean,
        // false: butonlar yalnızca odaklanınca görünür (ana yorum kutusu)
        alwaysExpanded: Boolean,
        avatar: {
            type: Boolean,
            default: true,
        },
        avatarSize: {
            type: String,
            default: 'md',
        },
    })

    const emit = defineEmits(['cancel'])

    const page = usePage()
    const {requireAuth} = useAuthPrompt()

    const text = ref(props.initialText)
    const focused = ref(props.alwaysExpanded)
    const processing = ref(false)
    const textarea = ref(null)
    const inputId = useId()

    const channel = computed(() => page.props.auth.channel)
    const canSubmit = computed(() => text.value.trim().length > 0 && text.value !== props.initialText)

    const onFocus = () => {
        if (!requireAuth()) {
            textarea.value.blur()
            return
        }

        focused.value = true
    }

    const cancel = () => {
        text.value = props.initialText
        focused.value = props.alwaysExpanded
        emit('cancel')
    }

    const onSubmit = async () => {
        if (!canSubmit.value || processing.value) {
            return
        }

        processing.value = true

        try {
            await props.submit(text.value.trim())
            text.value = ''
            focused.value = props.alwaysExpanded
            textarea.value?.blur()
        } finally {
            processing.value = false
        }
    }

    onMounted(() => {
        if (props.autofocus) {
            nextTick(() => {
                textarea.value?.focus()
                // İmleci (ör. "@kanal ") metnin sonuna taşı
                textarea.value?.setSelectionRange(text.value.length, text.value.length)
            })
        }
    })
</script>

<template>
<form class="flex items-start gap-3" @submit.prevent="onSubmit">
    <Avatar v-if="avatar" :src="channel?.channel_photo_url" :name="channel?.name ?? ''" :size="avatarSize"/>

    <div class="min-w-0 flex-1">
        <label class="sr-only" :for="inputId">{{ placeholder }}</label>
        <textarea :id="inputId" ref="textarea" v-model="text" rows="1"
                  :placeholder="placeholder"
                  maxlength="5000"
                  @focus="onFocus"
                  @keydown.ctrl.enter="onSubmit"
                  @keydown.meta.enter="onSubmit"
                  @keydown.esc="cancel"
                  class="field-sizing-content block max-h-60 min-h-8 w-full resize-none border-0 border-b border-line bg-transparent px-0 pt-1 pb-1.5 text-sm text-fg placeholder:text-fg-subtle focus:border-fg focus:ring-0 focus-visible:outline-none"></textarea>

        <div v-if="focused" class="mt-2 flex justify-end gap-2">
            <Button variant="ghost" size="sm" @click="cancel">{{ $t('İptal') }}</Button>
            <Button type="submit" size="sm" :disabled="!canSubmit" :loading="processing">{{ submitLabel }}</Button>
        </div>
    </div>
</form>
</template>
