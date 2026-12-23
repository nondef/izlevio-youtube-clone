<script setup>
    import Switch from "@Components/ui/Switch.vue";
    import {playerPreferences} from "@Composables/usePlayerPreferences.js";
    import {t} from "@Utils/i18n.js";

    const speeds = [0.5, 0.75, 1, 1.25, 1.5, 2]
    const qualities = [
        {value: 0, label: t('Otomatik (bağlantıya göre)')},
        {value: 1080, label: '1080p'},
        {value: 720, label: '720p'},
        {value: 480, label: '480p'},
        {value: 360, label: '360p (veri tasarrufu)'},
    ]

    const selectClass = 'h-10 w-full rounded-xl border border-line bg-canvas pr-8 pl-3 text-sm focus:border-accent focus:ring-3 focus:ring-accent/15 sm:w-56'
</script>

<template>
<section class="rounded-3xl border border-line bg-surface shadow-card p-6 sm:p-8" aria-labelledby="oynatma-title">
    <h2 id="oynatma-title" class="text-lg font-bold">{{ $t('Oynatma') }}</h2>
    <p class="mt-1 text-sm text-fg-muted">{{ $t('Videolar bu ayarlarla başlar; oynatıcıdan istediğiniz an değiştirebilirsiniz. Bu tercih bu tarayıcıda saklanır.') }}</p>

    <div class="mt-6 divide-y divide-line">
        <label class="flex flex-col gap-2 pb-5 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
            <span>
                <span class="block text-sm font-semibold">{{ $t('Varsayılan kalite') }}</span>
                <span class="mt-1 block text-sm text-fg-muted">{{ $t('Video bu kalitede yoksa altındaki en yakın kalite seçilir.') }}</span>
            </span>
            <select v-model.number="playerPreferences.quality" :class="selectClass">
                <option v-for="quality in qualities" :key="quality.value" :value="quality.value">{{ quality.label }}</option>
            </select>
        </label>

        <label class="flex flex-col gap-2 py-5 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
            <span class="block text-sm font-semibold">{{ $t('Varsayılan oynatma hızı') }}</span>
            <select v-model.number="playerPreferences.speed" :class="selectClass">
                <option v-for="speed in speeds" :key="speed" :value="speed">{{ speed === 1 ? 'Normal' : `${speed}x` }}</option>
            </select>
        </label>

        <div class="flex items-start justify-between gap-6 py-5">
            <div>
                <p id="autoplay-label" class="text-sm font-semibold">{{ $t('Otomatik oynat') }}</p>
                <p class="mt-1 text-sm text-fg-muted">
                    {{ $t('Video sayfası açılınca video kendiliğinden başlar. Bazı tarayıcılar sesli otomatik oynatmayı engelleyebilir.') }}
                </p>
            </div>
            <Switch v-model="playerPreferences.autoplay" aria-labelledby="autoplay-label"/>
        </div>

        <div class="flex items-start justify-between gap-6 pt-5">
            <div>
                <p id="ambient-label" class="text-sm font-semibold">{{ $t('Ortam modu') }}</p>
                <p class="mt-1 text-sm text-fg-muted">
                    {{ $t('Koyu temada videonun renkleri oynatıcının arkasına yumuşak bir ışık olarak yansır.') }}
                </p>
            </div>
            <Switch v-model="playerPreferences.ambient" aria-labelledby="ambient-label"/>
        </div>
    </div>
</section>
</template>
