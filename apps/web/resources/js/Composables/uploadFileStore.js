/**
 * Yüklenmekte olan dosyaları tarayıcının IndexedDB'sinde tutar. Sayfa yenilendiğinde
 * dosya buradan alınır ve yükleme kaldığı yerden sürer. Depolama kullanılamıyorsa
 * (gizli pencere, kota vb.) sessizce devre dışı kalır; yükleme yine çalışır ama
 * yenilemeden sonra devam edemez.
 */

const DB_NAME = 'video-uploads'
const STORE = 'files'

let dbPromise = null

function open() {
    dbPromise ??= new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1)
        request.onupgradeneeded = () => request.result.createObjectStore(STORE)
        request.onsuccess = () => resolve(request.result)
        request.onerror = () => reject(request.error)
    })

    return dbPromise
}

async function run(mode, action) {
    const db = await open()

    return new Promise((resolve, reject) => {
        const transaction = db.transaction(STORE, mode)
        const request = action(transaction.objectStore(STORE))
        transaction.oncomplete = () => resolve(request.result)
        transaction.onerror = () => reject(transaction.error)
        transaction.onabort = () => reject(transaction.error)
    })
}

export async function saveFile(id, file) {
    try {
        await run('readwrite', store => store.put(file, id))
        return true
    } catch {
        return false
    }
}

export async function loadFile(id) {
    try {
        return (await run('readonly', store => store.get(id))) ?? null
    } catch {
        return null
    }
}

export async function deleteFile(id) {
    try {
        await run('readwrite', store => store.delete(id))
    } catch {
        // Silinemezse bir sonraki temizlikte silinir
    }
}

/** Listede artık karşılığı olmayan dosyaları siler */
export async function pruneFiles(keepIds) {
    try {
        const keys = await run('readonly', store => store.getAllKeys())
        await Promise.all(keys.filter(key => !keepIds.includes(key)).map(deleteFile))
    } catch {
        // önemli değil
    }
}
