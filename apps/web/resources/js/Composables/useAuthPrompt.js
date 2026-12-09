import { ref } from "vue";
import { usePage } from "@inertiajs/vue3";

// Uygulama genelinde tek bir giriş penceresi; <AuthPrompt/> AppLayout içinde gösterir.
const open = ref(false)

export function useAuthPrompt() {
    const page = usePage()

    // Giriş yapılmışsa true döner; yapılmamışsa giriş penceresini açar.
    const requireAuth = () => {
        if (page.props.auth.user) {
            return true
        }

        open.value = true
        return false
    }

    return { open, requireAuth }
}
