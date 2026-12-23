<script setup>
    import {Link, usePage} from "@inertiajs/vue3";
    import {Globe, Lock, Play} from "@lucide/vue";

    defineProps({
        title: String,
        description: String,
        // Kapağın görseli ve "Oynat" butonu bu videodan gelir
        video: Object,
        total: Number,
        icon: [Object, Function],
        isPublic: Boolean,
        // {name, identifier}; verilmezse oturumdaki kullanıcı (kendi listeleri)
        owner: Object,
        // "Oynat": videoyu liste modunda açan adres (verilmezse yalnızca video)
        playHref: String,
    })

    const page = usePage()
</script>

<template>
<!-- Liste kapağı: ilk videonun görseliyle renklenir -->
<header class="relative isolate overflow-hidden rounded-3xl bg-zinc-900 p-5 text-white sm:p-6 lg:sticky lg:top-20 lg:min-h-[calc(100dvh-7rem)]">
    <img v-if="video?.video_thumbnail" :src="video.video_thumbnail" alt=""
         class="animate-ken-burns absolute inset-0 -z-10 size-full scale-125 object-cover opacity-70 blur-3xl saturate-150">
    <div class="absolute inset-0 -z-10 bg-gradient-to-b from-black/20 via-black/50 to-black/80"></div>

    <div class="flex flex-col gap-5 sm:flex-row lg:flex-col">
        <Link v-if="video" :href="playHref ?? route('view', {v: video.id})"
              class="animate-pop-in group relative block shrink-0 overflow-hidden rounded-2xl shadow-2xl sm:w-72 lg:w-full">
            <img :src="video.video_thumbnail" alt="" class="aspect-video w-full object-cover transition duration-500 group-hover:scale-105">
            <span class="absolute inset-0 flex items-center justify-center gap-2 bg-black/50 text-sm font-semibold opacity-0 transition-opacity group-hover:opacity-100">
                <Play class="size-5 fill-current"/>
                {{ $t('Oynat') }}
            </span>
        </Link>
        <div v-else class="flex aspect-video items-center justify-center rounded-2xl bg-white/10 sm:w-72 lg:w-full">
            <component :is="icon" class="size-12 text-white/60"/>
        </div>

        <div class="min-w-0">
            <h1 class="text-2xl font-bold tracking-tight break-words sm:text-3xl">{{ title }}</h1>
            <p class="mt-3 text-sm font-semibold">
                <Link v-if="owner?.identifier" :href="route('channel.home', {identifier: owner.identifier})" class="hover:underline">
                    {{ owner.name }}
                </Link>
                <template v-else>{{ owner?.name ?? page.props.auth.user?.name }}</template>
            </p>
            <p class="mt-1 flex items-center gap-1.5 text-sm text-white/70">
                <!-- Video kaldırılınca sayı kayarak güncellenir -->
                <span class="inline-flex overflow-hidden tabular-nums">
                    <Transition name="count" mode="out-in"><span :key="total">{{ total }}</span></Transition>
                </span>
                {{ $tc('video', total) }}
                <span aria-hidden="true">·</span>
                <template v-if="isPublic"><Globe class="size-3.5"/> {{ $t('Herkese açık') }}</template>
                <template v-else><Lock class="size-3.5"/> {{ $t('Gizli') }}</template>
            </p>
            <p v-if="description" class="mt-3 line-clamp-4 text-sm whitespace-pre-line text-white/80">{{ description }}</p>

            <div class="mt-5 flex flex-wrap gap-2">
                <Link v-if="video" :href="playHref ?? route('view', {v: video.id})"
                      class="inline-flex h-10 items-center gap-2 rounded-full bg-white px-5 text-sm font-semibold text-zinc-900 transition-colors hover:bg-white/85">
                    <Play class="size-4 fill-current"/>
                    {{ $t('Oynat') }}
                </Link>
                <slot name="actions"/>
            </div>
        </div>
    </div>
</header>
</template>
