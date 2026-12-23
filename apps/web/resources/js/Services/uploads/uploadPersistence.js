/**
 * Yükleme listesinin tarayıcıda (localStorage) saklanması: sayfa yenilenince ya da site yeniden
 * açılınca liste geri kurulur (bkz. Stores/uploadStore.js restore). Dosyaların kendisi IndexedDB'de
 * durur (bkz. uploadFileStore.js). Her kullanıcının listesi ayrıdır.
 */

const STORAGE_PREFIX = 'uploads:'
// Kullanıcının panelden kaldırdığı, hâlâ işlenen videolar: yeniden açılınca geri gelmesinler
const HIDDEN_PREFIX = 'uploads-hidden:'

// Depolama kapalıysa (gizli pencere vb.) ya da içerik bozuksa liste boş sayılır;
// yazılamazsa liste yalnızca bu oturumda tutulur
function readList(key) {
    try {
        const list = JSON.parse(localStorage.getItem(key) ?? '[]')
        return Array.isArray(list) ? list : []
    } catch {
        return []
    }
}

function writeList(key, list) {
    try {
        localStorage.setItem(key, JSON.stringify(list))
    } catch {
        // önemli değil
    }
}

export const readUploads = userId => readList(STORAGE_PREFIX + userId)

/** İptal edilenler saklanmaz; AbortController saklanamaz */
export const writeUploads = (userId, items) => writeList(STORAGE_PREFIX + userId, items
    .filter(item => item.state !== 'canceled')
    .map(({controller, ...item}) => item))

export const readHidden = userId => new Set(readList(HIDDEN_PREFIX + userId))

export const writeHidden = (userId, ids) => writeList(HIDDEN_PREFIX + userId, [...ids])

export const hideVideo = (userId, videoId) => writeHidden(userId, readHidden(userId).add(videoId))

/** Tarayıcıdaki tüm kullanıcıların listelerinde geçen yükleme kimlikleri */
export function storedUploadIds() {
    try {
        return Object.keys(localStorage)
            .filter(key => key.startsWith(STORAGE_PREFIX))
            .flatMap(readList)
            .map(item => item?.uploadId)
            .filter(Boolean)
    } catch {
        return []
    }
}
