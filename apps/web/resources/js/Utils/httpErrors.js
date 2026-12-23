import {t} from '@Utils/i18n.js';
/** Sunucu (Laravel) hatalarından kullanıcıya gösterilecek mesajlar */

/** Laravel doğrulama (422) cevabındaki ilk hata; yoksa genel mesaj */
export const firstValidationError = response =>
    Object.values(response.data.errors ?? {})[0]?.[0] ?? response.data.message

/** Axios hatasından kullanıcıya gösterilecek mesajı çıkarır */
export const errorMessageFrom = error => {
    const response = error?.response

    if (response?.status === 422) {
        return firstValidationError(response)
    }

    if (response?.status === 403) {
        return response.data?.message && response.data.message !== 'This action is unauthorized.'
            ? response.data.message
            : t('Bu işlem için yetkiniz yok.')
    }

    return t('Bir şeyler ters gitti. Lütfen tekrar deneyin.')
}
