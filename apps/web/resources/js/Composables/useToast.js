import {ref} from "vue";
import {errorMessageFrom} from "../Utils/httpErrors.js";

// Uygulama genelinde tek bir bildirim listesi; <Toaster/> AppLayout içinde gösterir.
const toasts = ref([])
let nextId = 0

const TOAST_DURATION_MS = 4000

const push = (message, type) => {
    const id = ++nextId
    toasts.value.push({id, message, type})
    setTimeout(() => dismiss(id), TOAST_DURATION_MS)
}

const dismiss = id => {
    toasts.value = toasts.value.filter(toast => toast.id !== id)
}

export function useToast() {
    return {
        toasts,
        dismiss,
        success: message => push(message, 'success'),
        error: errorOrMessage => push(
            typeof errorOrMessage === 'string' ? errorOrMessage : errorMessageFrom(errorOrMessage),
            'error'
        ),
    }
}
