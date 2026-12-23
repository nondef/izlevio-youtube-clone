import {ref} from "vue";
import {t} from "@Utils/i18n.js";

/**
 * Fortify'ın "password.confirm" korumalı uç noktaları için: parola son birkaç
 * dakikada onaylanmadıysa diyaloğu açar, onaylanınca bekleyen işlemi çalıştırır.
 */
export function usePasswordConfirmation() {
    const open = ref(false)
    const password = ref('')
    const error = ref('')
    const processing = ref(false)
    let pending = null

    const confirmThen = async action => {
        const {data} = await axios.get(route('password.confirmation'))

        if (data.confirmed) {
            return action()
        }

        pending = action
        password.value = ''
        error.value = ''
        open.value = true
    }

    const submit = async () => {
        processing.value = true
        error.value = ''

        try {
            await axios.post(route('password.confirm.store'), {password: password.value})
            open.value = false
            await pending?.()
            pending = null
        } catch (e) {
            error.value = e.response?.data?.errors?.password?.[0] ?? t('Parola onaylanamadı.')
        } finally {
            processing.value = false
            password.value = ''
        }
    }

    return {open, password, error, processing, confirmThen, submit}
}
