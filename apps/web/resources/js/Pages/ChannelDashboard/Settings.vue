<script setup>
    import {computed, ref} from "vue";
    import {router, useForm, usePage} from "@inertiajs/vue3";
    import {ExternalLink, Palette, Trash2} from "@lucide/vue";
    import ChannelDashboard from "@/Layouts/ChannelDashboard.vue";
    import Field from "@Components/ui/Field.vue";
    import ImagePicker from "@Components/Studio/ImagePicker.vue";
    import Button from "@Components/ui/Button.vue";
    import {useToast} from "@Composables/useToast.js";
    import {t} from "@Utils/i18n.js";

    const props = defineProps({
        channel: Object,
    })

    const toast = useToast()
    const appUrl = usePage().props.url

    const photoPicker = ref(null)
    const coverPicker = ref(null)

    const form = useForm({
        name: props.channel.name,
        identifier: props.channel.identifier,
        description: props.channel.description ?? '',
        photo: null,
        cover_photo: null,
    })

    const handlePreview = computed(() => `${appUrl.replace(/^https?:\/\//, '')}/@${form.identifier.replace(/^@/, '') || 'kanal'}`)

    const save = () => form
        .transform(data => ({...data, _method: 'put'}))
        .post(route('channel-dashboard.settings.update', {channel: props.channel.id}), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.defaults({...form.data(), identifier: props.channel.identifier, photo: null, cover_photo: null})
                form.reset()
                photoPicker.value?.reset()
                coverPicker.value?.reset()
                toast.success(t('Kanal güncellendi'))
            },
        })

    const discard = () => {
        form.reset()
        photoPicker.value?.reset()
        coverPicker.value?.reset()
    }

    const quickAction = (method, name, message) => router[method](route(name, {channel: props.channel.id}), {}, {
        preserveScroll: true,
        preserveState: false,
        onSuccess: () => toast.success(message),
    })
</script>

<template>
<ChannelDashboard :head-title="$t('Özelleştirme')" :title="$t('Kanal özelleştirme')"
                  :description="$t('Kanalınızın izleyicilere nasıl görüneceğini düzenleyin.')">
    <template #actions>
        <Button variant="outline" :href="route('channel.home', {identifier: channel.identifier})">
            <ExternalLink class="size-4"/> {{ $t('Kanalı görüntüle') }}
        </Button>
    </template>

    <form class="stagger space-y-6 pb-24" @submit.prevent="save">
        <!-- Görseller -->
        <section class="rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
            <h2 class="font-semibold">{{ $t('Marka görselleri') }}</h2>
            <p class="mt-1 text-sm text-fg-muted">{{ $t('Kapak ve profil fotoğrafınız kanal sayfanızda ve yorumlarınızda görünür.') }}</p>

            <div class="mt-6 grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_240px]">
                <ImagePicker ref="coverPicker" v-model="form.cover_photo" :label="$t('Kapak fotoğrafı')" aspect="aspect-[16/5]"
                             :current="channel.channel_cover_photo_url" :error="form.errors.cover_photo"
                             :hint="$t('En az 2048×640 piksel önerilir. JPG, PNG ya da WEBP, en fazla 4 MB.')"/>

                <div>
                    <ImagePicker ref="photoPicker" v-model="form.photo" :label="$t('Profil fotoğrafı')" aspect="aspect-square"
                                 rounded="rounded-full" class="w-40" :current="channel.channel_photo_url"
                                 :error="form.errors.photo" hint="En az 98×98 piksel, en fazla 2 MB."/>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Button v-if="channel.has_custom_photo" variant="outline" size="sm"
                                @click="quickAction('delete', 'channel-dashboard.channel-photo-delete', t('Profil fotoğrafı kaldırıldı'))">
                            <Trash2 class="size-4"/> {{ $t('Fotoğrafı kaldır') }}
                        </Button>
                        <Button v-else variant="outline" size="sm"
                                @click="quickAction('put', 'channel-dashboard.avatar-color-change', t('Avatar rengi değişti'))">
                            <Palette class="size-4"/> {{ $t('Rengi değiştir') }}
                        </Button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Temel bilgiler -->
        <section class="space-y-5 rounded-2xl border border-line bg-surface shadow-card p-5 sm:p-6">
            <h2 class="font-semibold">{{ $t('Temel bilgiler') }}</h2>
            <Field v-model="form.name" :label="$t('Kanal adı')" :maxlength="60" required :error="form.errors.name"
                   :hint="$t('Kanalınızı ve içeriklerinizi en iyi anlatan ad.')"/>
            <Field v-model="form.identifier" :label="$t('Kullanıcı adı')" prefix="@" :maxlength="30" required
                   :error="form.errors.identifier" autocomplete="off" spellcheck="false"/>
            <p class="-mt-3 text-xs text-fg-muted">
                {{ $t('Kanal adresiniz:') }} <span class="font-medium text-fg">{{ handlePreview }}</span>
                · {{ $t('Harf, rakam, tire ve alt çizgi kullanabilirsiniz.') }}
            </p>
            <Field v-model="form.description" :label="$t('Açıklama')" multiline :rows="5" :maxlength="1000"
                   :error="form.errors.description" :placeholder="$t('İzleyicilere kanalınızdan bahsedin')"/>
        </section>

        <!-- Kaydetme çubuğu -->
        <Transition enter-from-class="translate-y-full opacity-0" leave-to-class="translate-y-full opacity-0"
                    enter-active-class="transition duration-200" leave-active-class="transition duration-150">
            <div v-if="form.isDirty" class="pointer-events-none fixed inset-x-0 bottom-0 z-20 lg:left-64">
                <div class="mx-auto flex max-w-7xl items-center justify-end gap-3 px-4 pb-4 sm:px-6 lg:px-10">
                    <div class="pointer-events-auto flex items-center gap-3 rounded-2xl border border-line bg-surface-raised p-2 pl-4 shadow-pop">
                        <p class="text-sm font-medium">{{ $t('Kaydedilmemiş değişiklikler var') }}</p>
                        <Button variant="ghost" size="sm" @click="discard">{{ $t('Geri al') }}</Button>
                        <Button type="submit" size="sm" :loading="form.processing">{{ $t('Kaydet') }}</Button>
                    </div>
                </div>
            </div>
        </Transition>
    </form>
</ChannelDashboard>
</template>
