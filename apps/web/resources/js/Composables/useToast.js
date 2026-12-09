import {ref} from "vue";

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

/** Laravel doğrulama (422) cevabındaki ilk hata; yoksa genel mesaj */
export const firstValidationError = response =>
    Object.values(response.data.errors ?? {})[0]?.[0] ?? response.data.message

// Axios hatasından kullanıcıya gösterilecek mesajı çıkarır
const messageFrom = error => {
    const response = error?.response

    if (response?.status === 422) {
        return firstValidationError(response)
    }

    if (response?.status === 403) {
        return response.data?.message && response.data.message !== 'This action is unauthorized.'
            ? response.data.message
            : 'Bu işlem için yetkiniz yok.'
    }

    return 'Bir şeyler ters gitti. Lütfen tekrar deneyin.'
}

export function useToast() {
    return {
        toasts,
        dismiss,
        success: message => push(message, 'success'),
        error: errorOrMessage => push(
            typeof errorOrMessage === 'string' ? errorOrMessage : messageFrom(errorOrMessage),
            'error'
        ),
    }
}
