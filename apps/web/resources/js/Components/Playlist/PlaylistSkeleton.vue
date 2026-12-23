<template>
<div class="mt-1 space-y-1" role="status">
    <div v-for="n in 3" :key="n" class="flex skeleton gap-3 p-2 sm:pl-10">
        <div class="aspect-video w-40 shrink-0 rounded-xl bg-muted sm:w-44"></div>
        <div class="flex-1 space-y-2 pt-1">
            <div class="h-4 w-4/5 rounded-full bg-muted"></div>
            <div class="h-3 w-1/3 rounded-full bg-muted"></div>
        </div>
    </div>
    <span class="sr-only">{{ $t('Yükleniyor...') }}</span>
</div>
</template>
