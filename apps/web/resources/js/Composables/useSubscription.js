import {computed, ref} from "vue";
import {usePage} from "@inertiajs/vue3";
import {useAuthPrompt} from "./useAuthPrompt.js";
import {useToast} from "./useToast.js";
import {t} from "@Utils/i18n.js";

/**
 * Kanala abone olma / abonelikten çıkma.
 *
 * @param {Object} channel  { id, user_id, name, identifier, channel_photo_url, subscriptions_count, user_subscription }
 * @param {?Object} authUser oturumdaki kullanıcı
 */
export function useSubscription(channel, authUser) {
    const {requireAuth} = useAuthPrompt()
    const toast = useToast()
    const page = usePage()

    // Kenar çubuğundaki abonelik listesi sayfa yenilenmeden güncellenir
    const updateSidebar = subscribed => {
        const list = page.props.auth.subscriptions ?? []

        page.props.auth.subscriptions = subscribed
            ? [...list.filter(item => item.id !== channel.id), {
                id: channel.id,
                name: channel.name,
                identifier: channel.identifier,
                channel_photo_url: channel.channel_photo_url,
            }]
            : list.filter(item => item.id !== channel.id)
    }

    const subscription = ref(channel.user_subscription ?? null)
    const count = ref(channel.subscriptions_count ?? 0)
    const processing = ref(false)

    const owner = computed(() => !!authUser && channel.user_id === authUser.id)
    const subscribed = computed(() => !owner.value && !!subscription.value)

    const toggleSubscription = async () => {
        if (!requireAuth() || owner.value || processing.value) {
            return
        }

        processing.value = true

        try {
            if (subscribed.value) {
                await axios.delete(route('subscription.destroy', {
                    channel: channel.id,
                    subscription: subscription.value.id,
                }))
                subscription.value = null
                count.value--
                updateSidebar(false)
                toast.success(t(':name aboneliğinden çıkıldı', {name: channel.name}))
            } else {
                const {data} = await axios.post(route('subscription.store', {channel: channel.id}))
                subscription.value = data
                count.value++
                updateSidebar(true)
                toast.success(t(':name kanalına abone oldunuz', {name: channel.name}))
            }
        } catch (error) {
            toast.error(error)
        } finally {
            processing.value = false
        }
    }

    return {
        subscription,
        subscribed,
        count,
        owner,
        processing,
        toggleSubscription,
    }
}
