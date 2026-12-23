<script setup>
    import {CircleAlert, CircleCheck, X} from "@lucide/vue";
    import {watch} from "vue";
    import {usePage} from "@inertiajs/vue3";
    import {useToast} from "@Composables/useToast.js";

    const {toasts, dismiss, error} = useToast()

    // Sunucunun yönlendirmeyle gönderdiği hata (ör. süresi dolan oturum, bkz. bootstrap/app.php)
    const page = usePage()
    // Her yanıt yeni bir flash nesnesi getirir: aynı mesaj art arda gelse de gösterilir
    watch(() => page.props.flash, flash => flash?.error && error(flash.error), {immediate: true})
</script>

<template>
<div aria-live="polite" class="pointer-events-none fixed inset-x-0 bottom-[calc(1rem+var(--tabbar-h))] z-[60] flex flex-col items-center gap-2 px-4 sm:items-start sm:pl-6">
    <TransitionGroup enter-from-class="translate-y-2 opacity-0" leave-to-class="opacity-0"
                     enter-active-class="transition duration-200" leave-active-class="transition duration-150">
        <div v-for="toast in toasts" :key="toast.id" role="status"
             class="pointer-events-auto flex w-full max-w-sm items-center gap-3 rounded-xl bg-fg px-4 py-3 text-sm text-canvas shadow-xl">
            <CircleAlert v-if="toast.type === 'error'" class="size-5 shrink-0 text-accent"/>
            <CircleCheck v-else class="size-5 shrink-0 text-emerald-400 dark:text-emerald-600"/>
            <p class="flex-1">{{ toast.message }}</p>
            <button type="button" @click="dismiss(toast.id)" class="rounded-full p-1 opacity-70 hover:opacity-100" :aria-label="$t('Kapat')">
                <X class="size-4"/>
            </button>
        </div>
    </TransitionGroup>
</div>
</template>
