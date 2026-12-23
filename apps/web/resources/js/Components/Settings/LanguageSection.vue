<script setup>
    import {ref} from "vue";
    import {router} from "@inertiajs/vue3";
    import {locale} from "@Utils/i18n.js";

    // Dil adları kendi dillerinde (bkz. LanguageSwitcher.vue)
    const languages = [
        {code: 'tr', label: 'Türkçe', description: 'Türkiye'},
        {code: 'en', label: 'English', description: 'English (US)'},
    ]

    const saving = ref(null)

    // Hesaba kaydedilir; sayfa yeni dille baştan yüklenir
    const choose = code => {
        if (code === locale || saving.value) return

        saving.value = code
        router.put(route('locale.update'), {locale: code}, {
            preserveScroll: true,
            onSuccess: () => window.location.reload(),
            onError: () => saving.value = null,
        })
    }
</script>

<template>
<section class="scroll-mt-24 rounded-3xl border border-line bg-surface shadow-card p-6 sm:p-8"
         aria-labelledby="dil-title">
    <h2 id="dil-title" class="text-lg font-bold">{{ $t('Dil') }}</h2>
    <p class="mt-1 text-sm text-fg-muted">{{ $t('Arayüzün dili. Hesabınıza kaydedilir ve e-postalarda da kullanılır.') }}</p>
    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2" role="radiogroup" aria-labelledby="dil-title">
        <button v-for="language in languages" :key="language.code" type="button" role="radio"
                :lang="language.code" :aria-checked="locale === language.code" :disabled="!!saving"
                @click="choose(language.code)"
                :class="locale === language.code ? 'border-accent bg-accent-soft' : 'border-line hover:bg-muted/50'"
                class="flex flex-col items-start rounded-2xl border p-4 text-left transition disabled:opacity-60">
            <span class="block text-sm font-semibold">{{ language.label }}</span>
            <span class="block text-xs text-fg-muted">{{ language.description }}</span>
        </button>
    </div>
</section>
</template>
