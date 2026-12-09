// k6'yı çalıştırır: bilgisayarda k6 kuruluysa onu, değilse Docker'daki grafana/k6 imajını kullanır.
// Argümanlar k6 run'a aynen geçer:
//
//   npm run k6 -- guest.js -e PROFILE=load -e VUS=100
//
// Ortam: LOAD_TEST_URL (varsayılan http://localhost:8000). Sonuç özeti k6/results/ altına yazılır.

import {execFileSync, spawnSync} from 'node:child_process'
import fs from 'node:fs'
import path from 'node:path'
import {fileURLToPath} from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const k6Dir = path.join(root, 'k6')
const args = process.argv.slice(2)
const script = args.find(arg => arg.endsWith('.js'))

if (!script) {
    console.error('Kullanım: npm run k6 -- <guest.js|member.js> [-e PROFILE=load] [-e VUS=100] [k6 run seçenekleri]')
    process.exit(1)
}
if (!fs.existsSync(path.join(k6Dir, 'data.json'))) {
    console.error('k6/data.json yok: önce "npm run k6:prepare" çalıştırın')
    process.exit(1)
}

const baseUrl = process.env.LOAD_TEST_URL ?? 'http://localhost:8000'
const stamp = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19)
const report = `results/${path.basename(script, '.js')}-${stamp}`
fs.mkdirSync(path.join(k6Dir, 'results'), {recursive: true})

const hasLocalK6 = spawnSync('k6', ['version'], {stdio: 'ignore'}).status === 0
const rest = args.filter(arg => arg !== script)
// Özet JSON'a, grafikli rapor HTML'e (k6 web dashboard)
const k6Args = ['run', '--summary-export', `${report}.json`, ...rest]
const dashboard = {K6_WEB_DASHBOARD: 'true', K6_WEB_DASHBOARD_EXPORT: `${report}.html`}

let command, commandArgs
if (hasLocalK6) {
    command = 'k6'
    commandArgs = [...k6Args, '-e', `BASE_URL=${baseUrl}`, script]
} else {
    // Konteynerin içinden "localhost" bilgisayarın kendisi değildir
    const dockerUrl = baseUrl.replace(/\/\/(localhost|127\.0\.0\.1)([:/]|$)/, '//host.docker.internal$2')
    command = 'docker'
    commandArgs = [
        'run', '--rm', '-i', '--add-host=host.docker.internal:host-gateway',
        '-v', `${k6Dir}:/scripts`, '-w', '/scripts', '-p', '5665:5665',
        ...Object.entries(dashboard).flatMap(([key, value]) => ['-e', `${key}=${value}`]),
        // Panel konteynerin dışından açılabilsin
        '-e', 'K6_WEB_DASHBOARD_HOST=0.0.0.0',
        'grafana/k6:1.3.0',
        ...k6Args, '-e', `BASE_URL=${dockerUrl}`, '-e', 'HOST_ALIAS=host.docker.internal', script,
    ]
}

console.log(`> ${command} ${commandArgs.join(' ')}`)
try {
    console.log('Canlı grafikler: http://localhost:5665')
    execFileSync(command, commandArgs, {stdio: 'inherit', cwd: k6Dir, env: {...process.env, ...dashboard, MSYS_NO_PATHCONV: '1'}})
    console.log(`Rapor: k6/${report}.html`)
} catch (error) {
    // k6 eşik aşıldığında 99 ile çıkar; özet yine yazılmıştır
    process.exit(error.status ?? 1)
}
