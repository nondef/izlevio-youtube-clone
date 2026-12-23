<template>
<div role="status" class="skeleton">
    <div class="aspect-video w-full rounded-xl bg-muted"></div>
    <div class="mt-3 flex gap-3">
        <div class="size-9 shrink-0 rounded-full bg-muted"></div>
        <div class="flex-1 space-y-2 pt-1">
            <div class="h-3.5 w-11/12 rounded-full bg-muted"></div>
            <div class="h-3 w-2/3 rounded-full bg-muted"></div>
        </div>
    </div>
    <span class="sr-only">{{ $t('Yükleniyor...') }}</span>
</div>
</template>
