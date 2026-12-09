/**
 * Açıklamadaki zaman damgalarından bölümler (YouTube'un kurallarıyla):
 * satır başında bir zaman ve ardından başlık ("0:00 Giriş", "1:23 - Nakarat");
 * ilk bölüm 0:00'da başlar, en az 3 bölüm vardır, sıra artar ve her bölüm en az 10 sn sürer.
 * Kurallara uymayan açıklamada bölüm yoktur (boş dizi).
 *
 * @returns {{start: number, end: number, title: string}[]}
 */
export function parseChapters(description, duration) {
    const LINE = /^\s*(?:(\d{1,2}):)?(\d{1,2}):([0-5]\d)\s*[-–—:.)]?\s*(.+?)\s*$/

    const chapters = (description ?? '').split('\n')
        .map(line => line.match(LINE))
        .filter(Boolean)
        .map(match => ({
            start: Number(match[1] ?? 0) * 3600 + Number(match[2]) * 60 + Number(match[3]),
            title: match[4],
        }))

    if (chapters.length < 3 || chapters[0].start !== 0) {
        return []
    }

    const withEnds = chapters.map((chapter, index) => ({
        ...chapter,
        end: chapters[index + 1]?.start ?? duration ?? chapter.start,
    }))

    const valid = withEnds.every((chapter, index) =>
        (index === withEnds.length - 1 && !duration) || chapter.end - chapter.start >= 10)
        && (!duration || chapters.at(-1).start < duration)

    return valid ? withEnds : []
}

/** O anki bölüm */
export const chapterAt = (chapters, time) => chapters.findLast(chapter => time >= chapter.start) ?? null
