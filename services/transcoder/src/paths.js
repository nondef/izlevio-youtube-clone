import path from 'node:path'

/**
 * İstemciden gelen göreli bir yolu kök klasörün içinde çözer.
 * "../../etc/passwd" ya da mutlak yol gibi kök dışına çıkan her şeyi reddeder.
 */
export function resolveInside(root, relative) {
    if (typeof relative !== 'string' || relative.trim() === '') {
        throw new PathError('Yol boş olamaz')
    }

    if (path.isAbsolute(relative) || /^[a-zA-Z]:/.test(relative) || relative.includes('\0')) {
        throw new PathError('Yol göreli olmalı')
    }

    const resolved = path.resolve(root, relative)
    const fromRoot = path.relative(root, resolved)

    if (fromRoot === '' || fromRoot.startsWith('..') || path.isAbsolute(fromRoot)) {
        throw new PathError('Yol izin verilen klasörün dışına çıkıyor')
    }

    return resolved
}

/** Çıktı yollarını Laravel'e her işletim sisteminde aynı biçimde (ileri eğik çizgiyle) bildirir. */
export function toPosix(relative) {
    return relative.split(path.sep).join('/')
}

export class PathError extends Error {}
