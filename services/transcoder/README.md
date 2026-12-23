# Video dönüştürme servisi

Yüklenen videoları **HLS**'e (kalite seçenekli akış) dönüştüren küçük bir Node.js servisi.
Laravel uygulamasından bağımsız çalışır: tarayıcı kapansa, hatta servis ya da Laravel o an kapalı
olsa bile iş ve sonuç kaybolmaz. İki taraf yalnızca Redis üzerinden haberleşir; birbirine ağ
üzerinden ulaşmaları gerekmez.

Bu klasördeki Docker Compose üç servis başlatır: **Redis** (iş kuyruğu), **SeaweedFS** (S3 uyumlu
dosya depolama) ve **dönüştürme servisi**.

```
Laravel                           Redis                          Bu servis (1, 2, 3... örnek)
───────                           ─────                          ────────────────────────────
Tarayıcı ham videoyu SeaweedFS "uploads"a yükledi
XADD ──────────────────▶  transcode:jobs   [iş] [iş]  ────────▶  1. Hazırlık (her iş tek örneğe)
                                                                    ffprobe, küçük resim, kalite seçimi,
                                                                    zaman parçalarına bölme (CHUNK_SECONDS)
              transcode:tasks:high [ses] [360p:0] [360p:1]…  ◀──   iş birimlerini yaz
              transcode:tasks [480p:0]…[720p:0]…[1080p:0]…
                                                    └──────────▶  2. İş birimleri (örnekler arasında
                                                                    paylaşılır, aynı anda işlenir)
                                                                    FFmpeg: sesi ya da bir parçanın tek
                                                                    kalitesini üret → "videos"a yükle
                                                                    kalite tamamlanınca listesini birleştir,
                                                                    master.m3u8'i yeniden yaz
transcoder:listen ◀──────  transcode:events [başladı] [360p hazır] [%45] [bitti]  ◀── XADD
Video ilk kalite hazır olunca izlenebilir, son kalite bitince "hazır" (veritabanı → Reverb → tarayıcı)
Oynatıcı ◀── listeler Laravel'den, parçalar Laravel'in imzaladığı kısa ömürlü adresle "videos"tan
            (her istekte görme izni denetlenir: gizlenen / kaldırılan video oynatılamaz)
```

- **İki yönlü kuyruk Redis'te:** Laravel işi `transcode:jobs`'a yazar; servis ilerleme ve sonucu
  `transcode:events`'e yazar. Servis kapalıysa iş, Laravel'in dinleyicisi kapalıysa olaylar bekler; hiçbiri kaybolmaz.
- **Dosyalar nesne depolamada:** Laravel ile servis klasör paylaşmaz; ikisi farklı makinelerde çalışabilir.
  SeaweedFS yerine Cloudflare R2, AWS S3 ya da Backblaze B2 kullanmak için yalnızca `S3_*` ayarları değişir.
- **Çökmeye dayanıklı:** İş bitmeden onaylanmaz (`XACK`). Bir örnek çökerse işi bir süre sonra başka örnek (`XAUTOCLAIM`) ya da yeniden başlayan örnek alır. İş sürerken düzenli "hâlâ çalışıyorum" sinyali gönderilir.
- **Yatay ölçekleme:** Aynı kuyruktan okuyan birden fazla servis çalıştırılabilir (`docker compose up -d --scale transcoder=3`).
- **Parçalar ve kaliteler paralel:** Bir video tek bir uzun iş değildir. Video zaman parçalarına
  (`CHUNK_SECONDS`, varsayılan 60 sn) bölünür ve her parçanın her kalitesi ayrı bir iş birimidir; 1 saatlik
  bir videonun 1080p'si 60 birime ayrılır ve boştaki yuvalara / servis örneklerine dağılır. Ses ve en düşük
  kalite öncelikli kuyruğa (`transcode:tasks:high`) yazılır; kuyruk dolu olsa bile her video kısa sürede
  izlenebilir olur.
- **Kesintisiz birleşme:** Parça sınırları segment süresinin katıdır, anahtar kareler zamana göre zorlanır,
  her parçanın zaman damgaları ve segment numaraları videodaki yerinden başlar; parçaların segmentleri
  yeniden kodlanmadan uç uca eklenir. Video birden fazla parçaya bölündüyse B-kare kullanılmaz (aksi halde
  parça sınırında çözme zamanı geriye gider; bedeli aynı kalite için biraz daha yüksek bit hızıdır).
- **Ses ayrı ve tek parça:** Ses bir kez, bölünmeden kodlanır ve bütün kalitelerin paylaştığı ayrı bir
  listede durur (`audio/index.m3u8`, ana listede ses grubu). Parça parça kodlansaydı AAC kodlayıcısının
  başa eklediği ısınma çerçeveleri her parça sınırında duyulabilir kısa kesintiler yaratırdı.
- **Kaynak indirilmez:** S3 kipinde FFmpeg'e kaynağın süreli, imzalı adresi verilir; her birim yalnızca
  kendi parçasının baytlarını okur. (Aynı videonun onlarca birimi kaynağı onlarca kez indirmez.)
- **Bir kalite bozulsa da video yayında:** Bir kalitenin bir parçası üretilemezse o kalite atlanır (kalan
  parçaları işlenmez), video kalan kalitelerle tamamlanır. Ses ya da bütün kaliteler üretilemezse iş, kalan
  birimleri beklemeden başarısız olur.
- **Sonsuz döngü yok:** Bir iş `MAX_ATTEMPTS` kez başarısız olursa kalıcı olarak "başarısız" işaretlenir.
- **Akıllı kalite basamakları:** Kaynaktan büyük kalite üretilmez (720p videodan 1080p çıkmaz). Dikey videolar kısa kenara göre değerlendirilir.
- **Güvenlik:** Servis dışarıya açık bir adrese istek atmaz ve Laravel'in herkese açık bir bildirim adresi yoktur; haberleşme yalnızca Redis üzerinden olur. HTTP uçları `Bearer` token ister. İşlerdeki dosya yolları izin verilen klasörün ya da bucket'ın dışına çıkamaz. Ham videolar gizli bucket'ta durur.
- **Kesintisiz yenileme:** Her dönüştürme kendi klasörüne (`.../hls/<job_id>/`) yazar; yeni çıktı eskisine karışmaz. Bir kalitenin önce parçaları, en son oynatma listesi yüklenir. İş tamamlanınca eski klasörleri Laravel siler.

## Çalıştırma (önerilen: Docker)

FFmpeg imajın içinde, Redis ve SeaweedFS de ayrı konteynerler olarak gelir; bilgisayara bir şey kurmanız gerekmez.

1. Ayar dosyasını oluşturun:
   ```bash
   cp .env.example .env
   ```
2. Gizli anahtarları üretin ve hem bu `.env`'e hem de Laravel'in `.env`'ine **aynı** değerleri yazın:

   | Bu `.env` | Laravel `.env` | Üretmek için |
   |---|---|---|
   | `API_TOKEN` | `TRANSCODER_API_TOKEN` | `node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"` |
   | `S3_ACCESS_KEY` | `S3_ACCESS_KEY` | `node -e "console.log(require('crypto').randomBytes(10).toString('hex'))"` |
   | `S3_SECRET_KEY` | `S3_SECRET_KEY` | `node -e "console.log(require('crypto').randomBytes(24).toString('hex'))"` |

3. Servisleri depo kökünden başlatın (Compose tanımı kökteki `docker-compose.yml`'de):
   ```bash
   ./run.sh services up
   ```
4. Kontrol edin: <http://127.0.0.1:4000/health> → `{"status":"ok", ...}`

Laravel tarafında:
- `REDIS_CLIENT=predis`, `REDIS_HOST=127.0.0.1`, `REDIS_PORT=6379` (Redis bilgisayarınızın 6379 portunda yayında).
- `S3_ENDPOINT=http://127.0.0.1:8333`, `S3_MEDIA_URL=http://127.0.0.1:8333/media` (bkz. Laravel `.env.example`).
- Servisin olaylarını okuyan dinleyici: `php artisan transcoder:listen` (`composer dev` bunu da başlatır).

Loglar: `docker compose logs -f transcoder` · Durdurmak: `docker compose down`
(Redis verisi `redis-data`, dosyalar `storage-data` volume'unda kalır; `docker compose down -v` ikisini de siler.)

### Depolama (SeaweedFS)

| Adres | Ne |
|---|---|
| <http://127.0.0.1:8333> | S3 API (Laravel ve tarayıcı buraya bağlanır) |
| <http://127.0.0.1:8888> | Dosyalara göz atmak için web arayüzü (`/buckets/media`, `/buckets/videos`, `/buckets/uploads`) |

- `uploads`: ham videolar; yalnızca anahtarla erişilir. Dönüştürme bitince ham dosya silinir.
- `videos`: HLS videolar (dönüştürme çıktısı); yalnızca anahtarla erişilir. Tarayıcı dosyaları Laravel üzerinden
  alır (`VideoMediaController`): görme izni yoksa 404, varsa parça kısa ömürlü imzalı adrese yönlendirilir.
- `media`: küçük resimler, kanal fotoğrafları; herkes okuyabilir, kimse listeleyemez. HLS videolar burada TUTULMAZ.
- Bucket'lar ilk yazmada kendiliğinden oluşur. Tarayıcı erişimi (CORS) `S3_ALLOWED_ORIGINS` ile sınırlanabilir.

### Ekran kartıyla hızlandırma (NVIDIA)

`.env`'de `ENCODER=nvenc` yapın ve depo kökündeki `docker-compose.yml` içinde `transcoder` servisinin `deploy:` bölümünün yorumunu kaldırın.
Dönüştürme işlemciye göre çok daha hızlı olur; `CONCURRENCY` değerini de artırabilirsiniz.

## Docker olmadan çalıştırma

FFmpeg (`winget install --id Gyan.FFmpeg`), çalışan bir Redis ve S3 uyumlu bir depolama gerekir. Ardından:

```bash
npm install
npm start          # ya da geliştirirken: npm run dev (değişiklikte yeniden başlar)
```

Depolama servisi olmadan, Laravel'in `storage/` klasörlerini paylaşarak da çalışabilir:
bu `.env`'de `STORAGE_DRIVER=fs` (`INPUT_ROOT` / `OUTPUT_ROOT` Laravel'in `storage/app/private` ve
`storage/app/private/videos` klasörlerini gösterir), Laravel `.env`'inde `MEDIA_DISK=public` ve `RAW_VIDEO_DISK=local`.

## Kuyruk mesajı

Laravel şu alanlarla `XADD transcode:jobs MAXLEN ~ 10000 * ...` yapar:

| Alan | Açıklama |
|---|---|
| `job_id` | Laravel'in ürettiği iş kimliği (videoya kuyruğa yazmadan önce kaydedilir) |
| `external_id` | Video kimliği; olaylarda geri gönderilir |
| `input` | Kaynak dosyanın anahtarı (`uploads` bucket'ında; fs kipinde `INPUT_ROOT`'a göre) |
| `output_dir` | Çıktı klasörü (`videos` bucket'ında; fs kipinde `OUTPUT_ROOT`'a göre). Laravel her iş için ayrı klasör verir (`.../hls/<job_id>`) |
| `max_duration` | İsteğe bağlı: en uzun süre (sn). Aşan kaynak `ffprobe` sonrası, dönüştürülmeden kalıcı hatayla reddedilir |
| `max_source_height` | İsteğe bağlı: kaynağın kısa kenarı için üst sınır (ör. 2160); aşan reddedilir |
| `max_rendition` | İsteğe bağlı: üretilecek en yüksek kalite (ör. 720; Laravel depolama dolarken gönderir) |

Sınır alanı yoksa ya da geçersizse o sınır uygulanmaz (eski sürümün kuyruğa yazdığı işler etkilenmez).
Kaynak yalnızca MP4/MOV biçiminde (`-format_whitelist mov`) ve kendi protokolüyle (`-protocol_whitelist`: yerel
dosyada `file`, imzalı adreste `http,https,tcp,tls`) açılır.

Hazırlık bu işi **iş birimlerine** böler (`transcode:tasks` ve öncelikli `transcode:tasks:high`; ad
`REDIS_TASKS_STREAM` ile değişir): ses için bir birim (`unit=audio`) ve her parçanın her kalitesi için bir
birim (`rendition`: kalite basamağı, `chunk`: parçanın başlangıcı, süresi ve ilk segment numarası; JSON).
Hepsi `source` (kaynak bilgisi, JSON) taşır. Bu stream'leri yalnızca servis yazar ve okur.

Çıktı:

| Dosya | Yazan |
|---|---|
| `<output_dir>/thumbnail.jpg` | Hazırlık |
| `<output_dir>/<kalite>/segment_NNNNN.ts` | Her parça kendi segmentlerini (numaraları videodaki yerinden başlar) |
| `<output_dir>/<kalite>/index.m3u8` | Kalitenin son parçası bitince, bütün parçaların segmentlerinden birleştirilir |
| `<output_dir>/audio/index.m3u8` ve segmentleri | Ses birimi (yalnızca ses; kalitelerde ses yoktur) |
| `<output_dir>/master.m3u8` | Ses ve en az bir kalite hazır olunca; kaliteler tamamlandıkça yeniden yazılır |

## Olaylar

Servis her olayı `XADD transcode:events MAXLEN ~ 100000 * ...` ile yazar:

| Alan | Açıklama |
|---|---|
| `event` | `job.started`, `job.progress` (en fazla 3 sn'de bir, %5 adımlarla), `job.rendition_ready` (bir kalite hazır, iş sürüyor), `job.completed`, `job.failed`, `job.canceled` |
| `job_id`, `external_id` | Hangi iş, hangi video |
| `payload` | JSON: `status`, `progress` (bütün birimlerin piksel sayısı × parça uzunluğuna göre ağırlıklı ortalaması), `job.rendition_ready` ve bitişte `result` (oynatma listesi, küçük resim, süre, hazır kaliteler, `storage_bytes`: segmentlerin toplam boyutu), hatada `error` |

İlk `job.rendition_ready` ile video izlenebilir olur; aynı `master.m3u8` sonraki kaliteler bittikçe büyür.

Laravel bunları `laravel` tüketici grubuyla okur (`php artisan transcoder:listen`) ve işledikten sonra
onaylar. İşlenemeyen olay onaylanmaz, bir dakika sonra yeniden denenir (5 denemeden sonra atlanır).
Birden fazla Laravel sunucusu dinlerken her olay yalnızca birinde işlenir. Olaylar kuyruktan
budanacak kadar uzun süre okunmazsa `php artisan videos:sync-transcoding` (5 dakikada bir
zamanlanmış) durumu `GET /jobs/:id` ile servisten sorgular.

## HTTP API

`/health` dışındaki uçlar `Authorization: Bearer <API_TOKEN>` ister.

| Uç | Açıklama |
|---|---|
| `GET /health` | Sağlık kontrolü (Redis bağlantısı dahil) |
| `GET /jobs/:id` | İşin durumu, ilerlemesi ve sonucu. `404` = henüz hiçbir örnek almadı (kuyrukta) |
| `DELETE /jobs/:id` | İşi iptal eder; çalışıyorsa tüm örneklere yayınlanan mesajla durdurulur |

## Testler

Redis gerektiren testler `TEST_REDIS_URL`, depolama testleri `TEST_S3_ENDPOINT` tanımlıysa çalışır;
gerçek FFmpeg testi FFmpeg yoksa atlanır.

```bash
docker run -d --rm --name test-redis -p 127.0.0.1:6390:6379 redis:7-alpine
TEST_REDIS_URL=redis://127.0.0.1:6390 npm test
```

Depolama testleri için Compose'daki SeaweedFS kullanılabilir (depo kökünde `docker compose up -d storage`):

```bash
TEST_S3_ENDPOINT=http://127.0.0.1:8333 TEST_S3_ACCESS_KEY=<S3_ACCESS_KEY> TEST_S3_SECRET_KEY=<S3_SECRET_KEY> npm test
```

Hepsini (FFmpeg dahil) Docker imajında çalıştırmak için:

```bash
docker build -t video-transcoder:dev .
docker run --rm --add-host=host.docker.internal:host-gateway \
  -e TEST_REDIS_URL=redis://host.docker.internal:6390 \
  -e TEST_S3_ENDPOINT=http://host.docker.internal:8333 \
  -e TEST_S3_ACCESS_KEY=<S3_ACCESS_KEY> -e TEST_S3_SECRET_KEY=<S3_SECRET_KEY> \
  -v "$(pwd)/test:/app/test:ro" video-transcoder:dev sh -c 'node --test test/*.test.js'
```

## Dosya yapısı

| Dosya | Görevi |
|---|---|
| `src/server.js` | Giriş noktası; Redis bağlantıları, işçi, iptal aboneliği ve düzgün kapanış |
| `src/app.js` | HTTP API (Fastify): sağlık, durum, iptal |
| `src/worker.js` | Kuyruktan iş alır: hazırlık (analiz, küçük resim, iş birimleri) ve iş birimleri (ses, parça × kalite); listeleri birleştirir, onaylar, ilerlemeyi bildirir |
| `src/chunks.js` | Zaman parçaları, iş birimleri ve kalitelerin durumu |
| `src/playlist.js` | Ana oynatma listesi (ses grubuyla) ve parçalardan birleştirilen kalite listeleri |
| `src/storage.js` | Kaynağı okuma (S3'te imzalı adres) ve çıktıyı yayınlama: S3 (SeaweedFS vb.) ya da paylaşılan klasör |
| `src/queue.js` | Redis Streams: öncelik sırasıyla okuma, onay, çökmüş örnekten devralma, canlılık sinyali |
| `src/status.js` | İş durumu kayıtları (Redis): plan, birimlerin durumu, segmentleri ve ilerlemesi, oynatma listesi kilidi, iptal yayını |
| `src/ffmpeg.js` | ffprobe analizi, FFmpeg komutları ve çalıştırma |
| `src/ladder.js` | Kalite basamakları |
| `src/events.js` | İşin olaylarını Laravel için Redis olay kuyruğuna yazma |
| `src/paths.js` | Güvenli yol çözümleme |
| `src/config.js` | Ortam değişkenlerinin doğrulanması |
