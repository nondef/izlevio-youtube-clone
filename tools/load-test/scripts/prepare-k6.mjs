// k6 yük testi için veri hazırlığı (veritabanı değiştikçe yeniden çalıştırın):
// demo kullanıcıları, yayındaki videoları (HLS adresleriyle), kanalları ve arama kelimelerini
// siteden alıp k6/data.json'a yazar.
//
// Gereken: veritabanı açık ve demo veriler yüklü olmalı (DatabaseSeeder).
//
//   npm run k6:prepare

import {execFileSync} from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import {fileURLToPath} from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const artisan = path.resolve(root, '../../apps/web/artisan')

// Yalnızca bu şifreyle girilebilen hesaplar alınır (demo kullanıcılar); kendi hesaplarınız dışarıda kalır.
// k6'ya da aynı şifre verilmeli: npm run k6 -- member.js -e PASSWORD=...
const password = process.env.LOAD_TEST_PASSWORD ?? 'password'

const query = [
    `$password = base64_decode('${Buffer.from(password).toString('base64')}');`,
    '$users = App\\Models\\User::has(\'channel\')->whereDoesntHave(\'activeBan\')->orderBy(\'id\')->limit(200)->get()'
        + '->filter(fn ($user) => Illuminate\\Support\\Facades\\Hash::check($password, $user->password))->pluck(\'email\')->values();',
    '$videos = App\\Models\\Video::published()->latest()->limit(200)->get()->map(fn ($video) => [\'id\' => $video->id, \'url\' => $video->video_url]);',
    '$channels = App\\Models\\Channel::orderBy(\'id\')->limit(200)->pluck(\'identifier\');',
    '$terms = $videos->isEmpty() ? collect() : App\\Models\\Video::published()->limit(100)->pluck(\'title\')'
        + '->map(fn ($title) => Illuminate\\Support\\Str::of($title)->before(\' \')->limit(20, \'\')->toString())->filter()->unique()->values();',
    'echo json_encode(compact(\'users\', \'videos\', \'channels\', \'terms\'));',
].join(' ')

// Laravel Herd PHP'yi Windows'ta php.bat olarak sunar; Node .bat'ı kabuksuz çalıştıramaz.
// Bu durumda .bat'ın içindeki php.exe kullanılır (run.sh'deki use_windows_php_bat gibi).
function php() {
    if (process.platform !== 'win32') return 'php'

    try {
        const bat = execFileSync('where', ['php.bat'], {encoding: 'utf8'}).split(/\r?\n/)[0].trim()
        const exe = fs.readFileSync(bat, 'utf8').match(/"([^"]+\.exe)"/i)?.[1]
        if (exe && fs.existsSync(exe)) return exe
    } catch {
        // php.bat yok: PATH'teki php.exe kullanılır
    }

    return 'php'
}

const output = execFileSync(php(), [artisan, 'tinker', `--execute=${query}`], {encoding: 'utf8'})
const data = JSON.parse(output.trim().split(/\r?\n/).at(-1))

if (!data.users.length) throw new Error('Bu şifreyle girilebilen, kanalı olan kullanıcı yok: önce demo verileri yükleyin (php artisan db:seed)')
if (!data.videos.length) console.warn('! Yayında video yok: izleme ve HLS adımları atlanacak')

fs.writeFileSync(path.join(root, 'k6', 'data.json'), `${JSON.stringify(data, null, 2)}\n`)
console.log(`✓ k6/data.json: ${data.users.length} kullanıcı, ${data.videos.length} video, `
    + `${data.channels.length} kanal, ${data.terms.length} arama kelimesi`)
