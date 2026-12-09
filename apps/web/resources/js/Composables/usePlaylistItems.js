import {ref, watch} from "vue";
import {useIntersectionObserver} from "@vueuse/core";
import {useToast} from "./useToast.js";
import {mergeById} from "./useLiveVideoList.js";

/**
 * Videoyu liste modunda açan adres (/view?v=...&list=...); sıralama listenin
 * varsayılanından farklıysa kuyruk da aynı sırada gelir (bkz. PlaybackQueue).
 */
export const listVideoHref = (videoId, list, sort, defaultSort) =>
    route('view', {v: videoId, list, ...(sort && sort !== defaultSort ? {sort} : {})})

/**
 * "Daha sonra izle" ve "Beğendiğim videolar" gibi listelerin ortak davranışı:
 * kaydırdıkça sonraki sayfayı yükler, bir videoyu hemen listeden düşürüp
 * istek başarısız olursa geri koyar.
 *
 * @param {Object} props  sayfa prop'ları ({items, total})
 */
export function usePlaylistItems(props) {
    const toast = useToast()

    const items = ref(props.items)
    const total = ref(props.total)
    const loading = ref(false)
    const sentinel = ref(null)

    // Sıralama değişince ya da sayfa yenilenince liste baştan kurulur
    watch(() => props.items, fresh => items.value = fresh)
    watch(() => props.total, fresh => total.value = fresh)

    const loadMore = async () => {
        if (loading.value || !items.value.next_page_url) {
            return
        }

        loading.value = true
        const source = items.value

        try {
            const {data} = await axios.get(source.next_page_url)

            // Bu arada liste yenilendiyse (sıralama değişti vb.) eski listenin sonraki sayfası eklenmez
            if (items.value !== source) return

            items.value = {...data, data: mergeById(items.value.data, data.data)}
        } catch (error) {
            toast.error(error)
        } finally {
            loading.value = false
        }
    }

    useIntersectionObserver(sentinel, ([entry]) => entry?.isIntersecting && loadMore(), {rootMargin: '400px'})

    const remove = async (item, url, message) => {
        const index = items.value.data.indexOf(item)
        // Zaten kaldırıldıysa (çift tıklama) ya da liste bu arada yenilendiyse işlem yapılmaz;
        // aksi halde splice(-1) listenin son öğesini silerdi
        if (index === -1) return

        items.value.data.splice(index, 1)
        total.value--

        try {
            await axios.delete(url)
            toast.success(message)
        } catch (error) {
            items.value.data.splice(index, 0, item)
            total.value++
            toast.error(error)
        }
    }

    return {items, total, loading, sentinel, remove}
}
