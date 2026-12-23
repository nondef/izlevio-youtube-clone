// Çeviri denetimi: kodda kullanılan Türkçe anahtarları (t, tc, $t, $tc, __, trans_choice)
// toplar ve lang/en.json'da karşılığı olmayanları, kullanılmayan karşılıkları listeler.
// Kullanım: npm run i18n:check  (eksik varsa çıkış kodu 1)
import {readdirSync, readFileSync, statSync} from 'node:fs'
import {join, relative} from 'node:path'
import {fileURLToPath} from 'node:url'

const root = fileURLToPath(new URL('..', import.meta.url))
const dirs = ['resources/js', 'resources/views', 'app', 'routes']
const extensions = ['.vue', '.js', '.php']

// $t('...'), t("..."), tc(`...`), __('...'), trans_choice('...') — tek tırnak, çift tırnak, ters tırnak
const pattern = /(?<![\w.])(?:\$?tc?|__|trans_choice|@lang)\(\s*(['"`])((?:\\.|(?!\1).)*?)\1/gs

const ignored = ['resources/js/Utils/i18n.js']

const walk = dir => readdirSync(dir).flatMap(name => {
    const path = join(dir, name)

    return statSync(path).isDirectory() ? walk(path) : extensions.some(ext => path.endsWith(ext)) ? [path] : []
})

const unescape = (key, quote) => key.replaceAll(`\\${quote}`, quote).replaceAll('\\\\', '\\')

const used = new Map()

for (const dir of dirs) {
    for (const file of walk(join(root, dir))) {
        if (ignored.includes(relative(root, file).replaceAll('\\', '/'))) continue

        for (const [, quote, key] of readFileSync(file, 'utf8').matchAll(pattern)) {
            // Ters tırnaklı ve ${...} içeren metin anahtar olamaz
            if (quote === '`' && key.includes('${')) {
                console.warn(`Uyarı: değişken içeren anahtar (${relative(root, file)}): ${key}`)
                continue
            }

            const clean = unescape(key, quote)
            used.set(clean, [...(used.get(clean) ?? []), relative(root, file)])
        }
    }
}

const en = JSON.parse(readFileSync(join(root, 'lang/en.json'), 'utf8'))
// Laravel'in kendi İngilizce anahtarları (lang/tr.json): İngilizcede kendileri görünür
const frameworkKeys = new Set(Object.keys(JSON.parse(readFileSync(join(root, 'lang/tr.json'), 'utf8'))))

const missing = [...used.keys()].filter(key => !(key in en) && !frameworkKeys.has(key))
const unused = Object.keys(en).filter(key => !used.has(key))

if (unused.length) {
    console.log(`\nKullanılmayan ${unused.length} çeviri:`)
    unused.forEach(key => console.log(`  - ${key}`))
}

if (missing.length) {
    console.log(`\nlang/en.json'da eksik ${missing.length} çeviri:`)
    missing.forEach(key => console.log(`  - ${JSON.stringify(key)}  (${used.get(key)[0]})`))
    process.exitCode = 1
} else {
    console.log(`\n${used.size} anahtarın hepsi çevrilmiş.`)
}
