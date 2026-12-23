<script setup>
    import {ref, watch} from "vue";
    import {DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle} from "reka-ui";
    import {X} from "@lucide/vue";
    import Button from "@Components/ui/Button.vue";
    import {firstValidationError} from "@Utils/httpErrors.js";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    // Video ya da yorum şikayeti; yönetim panelinde Moderasyon → Şikayetler'e düşer
    const props = defineProps({
        // 'video' | 'comment'
        type: {
            type: String,
            required: true,
        },
        id: {
            type: String,
            required: true,
        },
    })

    const open = defineModel('open', {type: Boolean, default: false})

    const toast = useToast()

    // Değerler App\Enums\ReportReason ile aynı olmalı
    const reasons = [
        {value: 'spam', label: t('Spam veya yanıltıcı'), hint: t('Toplu reklam, sahte bağlantılar, tıklama tuzağı')},
        {value: 'harassment', label: t('Taciz veya zorbalık'), hint: t('Birini hedef alan, aşağılayan içerik')},
        {value: 'hate', label: t('Nefret söylemi'), hint: t('Kimlik özelliklerine yönelik saldırı')},
        {value: 'violence', label: t('Şiddet içeren içerik'), hint: t('Şiddeti öven ya da kışkırtan içerik')},
        {value: 'sexual', label: t('Cinsel içerik')},
        {value: 'misinformation', label: t('Yanlış bilgi'), hint: t('Zarar verebilecek yanıltıcı iddialar')},
        {value: 'copyright', label: t('Telif hakkı ihlali')},
        {value: 'other', label: t('Diğer')},
    ]

    const reason = ref(null)
    const details = ref('')
    const error = ref(null)
    const submitting = ref(false)

    // Her açılışta boş başlar
    watch(open, value => {
        if (value) {
            reason.value = null
            details.value = ''
            error.value = null
        }
    })

    const submit = async () => {
        submitting.value = true
        error.value = null

        try {
            await axios.post(route('reports.store'), {
                type: props.type,
                id: props.id,
                reason: reason.value,
                details: details.value.trim() || null,
            })

            open.value = false
            toast.success(t('Şikayetiniz alındı. Teşekkürler, inceleyeceğiz.'))
        } catch (exception) {
            // Doğrulama hataları (ör. kendi içeriğini şikayet) pencerede gösterilir
            if (exception.response?.status === 422) {
                error.value = firstValidationError(exception.response)
            } else {
                toast.error(exception)
            }
        } finally {
            submitting.value = false
        }
    }
</script>

<template>
<DialogRoot v-model:open="open">
    <DialogPortal>
        <DialogOverlay class="fixed inset-0 z-50 bg-overlay data-[state=open]:animate-fade-in data-[state=closed]:animate-fade-out"/>
        <DialogContent class="fixed top-1/2 left-1/2 z-50 flex max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 flex-col rounded-2xl border border-line bg-surface-raised shadow-pop data-[state=open]:animate-pop-in data-[state=closed]:animate-pop-out">
            <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-1">
                <DialogTitle class="text-lg font-semibold">{{ type === 'video' ? $t('Videoyu şikayet et') : $t('Yorumu şikayet et') }}</DialogTitle>
                <DialogClose as-child>
                    <Button variant="ghost" size="icon-sm" :aria-label="$t('Kapat')">
                        <X class="size-4"/>
                    </Button>
                </DialogClose>
            </div>
            <DialogDescription class="px-5 text-sm text-fg-muted">
                {{ $t('Şikayetiniz anonimdir; içerik sahibi kimin şikayet ettiğini görmez.') }}
            </DialogDescription>

            <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="submit">
                <fieldset class="min-h-0 flex-1 overflow-y-auto px-3 py-3">
                    <legend class="sr-only">{{ $t('Şikayet nedeni') }}</legend>
                    <label v-for="option in reasons" :key="option.value"
                           class="flex cursor-pointer items-start gap-3 rounded-xl px-2 py-2 hover:bg-muted">
                        <input v-model="reason" type="radio" name="reason" :value="option.value" class="mt-0.5 size-5 accent-accent">
                        <span class="min-w-0">
                            <span class="block text-sm">{{ option.label }}</span>
                            <span v-if="option.hint" class="block text-xs text-fg-muted">{{ option.hint }}</span>
                        </span>
                    </label>

                    <div v-if="reason" class="mt-2 px-2">
                        <label for="report-details" class="mb-1.5 flex items-baseline justify-between text-sm font-medium">
                            {{ $t('Ayrıntı ekleyin (isteğe bağlı)') }}
                            <span class="text-xs font-normal text-fg-subtle tabular-nums">{{ details.length }}/500</span>
                        </label>
                        <textarea id="report-details" v-model="details" rows="3" maxlength="500"
                                  :placeholder="$t('Sorunu kısaca anlatın')"
                                  class="block w-full resize-none rounded-xl border border-line bg-canvas px-3.5 py-2.5 text-sm text-fg placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15"></textarea>
                    </div>
                </fieldset>

                <p v-if="error" class="px-5 pb-2 text-sm text-red-600 dark:text-red-400" role="alert">{{ error }}</p>

                <div class="flex justify-end gap-2 border-t border-line p-3">
                    <DialogClose as-child>
                        <Button variant="ghost">{{ $t('Vazgeç') }}</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="!reason" :loading="submitting">{{ $t('Şikayet et') }}</Button>
                </div>
            </form>
        </DialogContent>
    </DialogPortal>
</DialogRoot>
</template>
