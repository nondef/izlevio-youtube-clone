<a id="english"></a>

# Scalable video processing plan

**English** · [Türkçe](#turkce)

Goal: when many users upload videos at the same time, none of them should wait long, and the system should grow linearly as capacity is added.

The plan has three steps. Each step works on its own and is a prerequisite for the next, but doesn't require it.

| Step | What it solves | Where it changes | Size |
|---|---|---|---|
| 1. Fair queuing per channel | One user's many uploads don't hold up everyone else | Laravel | Small |
| 2. Each quality as a separate job | A video is processed in parallel on multiple transcoders; the low quality becomes watchable first | Service + Laravel | Medium |
| 3. Splitting into time chunks | Long videos are also ready within minutes | Service (+ offline download) | Large |

---

## Starting point

```mermaid
flowchart LR
    L["Laravel<br/>SubmitVideoForTranscoding"] -->|XADD| S[("transcode:jobs<br/>Redis Stream")]
    S -->|XREADGROUP| W1["Transcoder 1<br/>CONCURRENCY slots"]
    S -->|XREADGROUP| W2["Transcoder 2"]
    W1 -->|single FFmpeg: all qualities| M[("media bucket")]
    W1 -->|events| E[("transcode:events")]
    E --> LL["transcoder:listen"]
```

**What works well (to keep):**
- Redis Streams consumer group: each job goes to a single transcoder, and capacity grows as machines are added.
- A crashed transcoder's job is passed to another via `XAUTOCLAIM`; long jobs signal liveness with `touch`.
- Cancellation is broadcast to all instances via pub/sub.

**Limits:**
1. The queue only looks at arrival order. A channel that uploads 50 videos fills every slot.
2. A video is processed with all its qualities in a single FFmpeg process ([ffmpeg.js](../services/transcoder/src/ffmpeg.js) `buildHlsArgs`). A long video occupies one slot for hours; idle transcoders can't help with it.
3. A video only becomes watchable once every quality is finished. Visibility depends on `processing_percentage === 100` ([Video.php](../apps/web/app/Models/Video.php) `isPublic`, `scopePublished`, [VideoObserver.php](../apps/web/app/Observers/VideoObserver.php)).

---

## Step 1: Fair queuing per channel

> **Status: implemented.** Setting: `TRANSCODER_PER_CHANNEL_LIMIT` (apps/web/.env). Code: `SubmitVideoForTranscoding`, `ApplyTranscodingUpdate`, `VideoObserver::deleted`, `videos:sync-transcoding`. In addition, a video deleted while processing also frees the channel's slot.

### Idea

Enforce fairness **in Laravel, before the job is queued**, not in the transcoder. Each channel has at most `N` videos in the Redis queue at a time (suggested: `N = 1`). The rest wait in the database as `pending`. When one of the channel's videos finishes (or fails), the next `pending` video is queued.

The Redis queue still processes in arrival order. But because each channel has at most `N` jobs in the queue, the order naturally rotates between channels:

```
Channel A uploaded 10 videos, Channel B 1, Channel C 1 (N = 1):

Redis queue:    A1  B1  C1          ← one from each channel
Pending in DB:  A2 … A10
When A1 finishes, A2 is queued:  B1  C1  A2
```

Why not in the transcoder: Redis Streams has no way to "skip a message and read it later". If a transcoder picks up a job from a channel over its limit, it has to re-queue it, which messes up the order and the attempt counts. Laravel, on the other hand, already knows from the database which of the channel's videos are being processed (`transcode_status`).

### Changes

- **`config/transcoding.php`**: `per_channel_limit` (env: `TRANSCODE_PER_CHANNEL_LIMIT`, default 1).
- **`SubmitVideoForTranscoding`**:
  - A lock is taken for the channel (`Cache::lock("transcode:channel:{id}", 10)`), so two uploads finishing at the same moment can't exceed the limit together.
  - Inside the lock, the channel's `queued` and `processing` videos are counted. If the count is at the limit, the video stays `pending` and the job ends. Otherwise it's set to `queued` and pushed to the queue as before.
- **New action: `SubmitNextPendingVideo(Channel $channel)`**: finds the channel's oldest `pending` video (by `created_at`) and submits it via `SubmitVideoForTranscoding`.
- **`ApplyTranscodingUpdate`**: calls `SubmitNextPendingVideo` after `complete` and `fail`. Cancellation also goes through the `fail` path, so it's covered too.
- **Safety net**: `transcoder:sync` (scheduled task) also finds channels below the limit that still have `pending` videos and submits them. The queue doesn't get stuck even if an event is lost.
- **UI**: `pending` and `queued` are already shown as "queued" in the studio; no change needed. A message like "Queued (3 videos ahead of you)" could be added later.

### Tests

- Three uploads from the same channel: only 1 is queued, 2 stay `pending`.
- Two different channels: both are queued.
- When a `completed` event arrives, the next `pending` video is queued. Same for `failed` and `canceled`.
- Lost event scenario: `transcoder:sync` finds the stuck channel and submits it.

---

## Step 2: Each quality as a separate job

> **Status: implemented.** Differences from the plan: `master.m3u8` doesn't include `CODECS` (the profile level chosen by the encoder isn't guessed; players open it without this field). A video cancelled while processing may keep `playable_at` set. During the migration, if a job writing in the old format (to the `hls/` root) completes, its quality folders aren't deleted.

### Idea

Previously one video = one job = one FFmpeg process. In the new structure a video is processed in two stages:

1. **Preparation job** (short): the source is inspected with `ffprobe`, a thumbnail is extracted and qualities are selected. A separate **quality job** is queued for each quality.
2. **Quality jobs** (long): each produces and uploads a single quality (e.g. only 720p). Different transcoders process different qualities of the same video **at the same time**.

The lowest quality (360p) finishes fastest. As soon as it's done the video becomes watchable, and the other qualities are added to the player later.

```mermaid
flowchart TD
    L["Laravel"] -->|XADD| J[("transcode:jobs")]
    J --> P["Preparation job<br/>ffprobe · thumbnail · quality selection"]
    P -->|360p first| TH[("transcode:tasks:high")]
    P -->|720p, 1080p| TL[("transcode:tasks")]
    TH --> W1["Transcoder A<br/>360p"]
    TL --> W2["Transcoder B<br/>720p"]
    TL --> W3["Transcoder C<br/>1080p"]
    W1 --> M[("media/…/hls/&lt;jobId&gt;/360p")]
    W2 --> M
    W3 --> M
    W1 & W2 & W3 -->|"quality done → master.m3u8 rewritten"| E[("transcode:events")]
    E --> LL["Laravel: first quality → watchable<br/>last quality → complete"]
```

### Why it's possible

For the player to switch between qualities smoothly, keyframes must be aligned. The existing command does this time-based with `-force_key_frames expr:gte(t,n_forced*6)`, so alignment doesn't depend on a single FFmpeg process. Even when qualities are produced in separate processes with the same settings, segment boundaries land in the same places.

### Service changes (services/transcoder)

**Queues**
- `transcode:jobs`: the queue Laravel writes to stays as is. From now on it carries preparation jobs.
- `transcode:tasks:high` / `transcode:tasks`: quality jobs. Each transcoder first checks the `high` queue without blocking, and if it's empty waits on both with `BLOCK`. This way, however full the queue is, every video's 360p jumps ahead and users can watch their videos early.
- Quality job fields: `job_id`, `external_id`, `input`, `output_dir`, `rendition` (JSON: name, height, bitrates), `source` (JSON: duration, dimensions, whether it has audio).

**Job state (Redis hashes)**
- `transcode:job:<id>` stays as before. New fields: `renditions_total`, `renditions_done`.
- `transcode:job:<id>:renditions`: status and progress of each quality (`720p` → `{status, progress, attempts}`).
- Overall progress is an average weighted by each quality's pixel count. 1080p is roughly 9 times heavier than 360p, so a simple average would be misleading.

**FFmpeg**
- `buildHlsArgs` is simplified to produce a single quality: `split` and `var_stream_map` are removed; the output becomes `<outputDir>/<rendition>/index.m3u8`. Audio is encoded separately for each quality; this is cheap.
- **The master playlist (`master.m3u8`) is now written by the service**, not by FFmpeg. A new `buildMasterPlaylist(renditions, source)` function generates the `BANDWIDTH`, `RESOLUTION` and `CODECS` lines for the finished qualities.
- Each time a quality finishes, `master.m3u8` is rewritten with the qualities finished so far. To avoid a race when two qualities finish at once, the set of finished qualities is written to Redis atomically (`SADD` + read, inside `MULTI`) and the playlist is generated from that set. The last writer always sees the most up-to-date set.

**Versioned output folder**
- Previously, reprocessing overwrote the same `hls/` folder and stale files were removed with `#deleteStale`. With qualities uploaded separately, this would let viewers see a mix of old and new files.
- New path: `…/videos/<id>/hls/<jobId>/`. Each transcoding run writes to its own folder. When Laravel receives the completion event, it deletes the old `jobId` folder. `#deleteStale` is removed.

**New event: `job.rendition_ready`**
- Fields: `{rendition, playlist (master path), renditions_done, renditions_total}`.
- `job.completed` is sent when the last quality finishes, with the existing `result` format. This keeps Laravel's completion logic almost unchanged.

**Errors and cancellation**
- The attempt count (`MAX_ATTEMPTS`) is tracked per quality job.
- **If at least one quality succeeds, the video is still "ready"**, and the missing quality is logged. If every quality fails, the job is considered failed. From the user's point of view, a missing 1080p is better than a video that won't open at all.
- The cancel message carries the `jobId` as before. Transcoders stop every quality job belonging to that job; for this, the `active` map becomes `jobId → [AbortController]`.

**Downloading the source**
- Each quality job downloads the source separately. 4 qualities means downloading the source 4 times. Since SeaweedFS is on the same network, this is acceptable.
- Next improvement: give FFmpeg a signed URL instead of downloading (`-i https://…`). FFmpeg streams it while reading and nothing is written to disk.

### Laravel changes (apps/web)

**Separating "watchable" from "100 percent".** This is the part of the step that touches the most places. `processing_percentage === 100` is currently used to mean "watchable" (`isPublic`, `scopePublished`, `VideoObserver`, studio components; about 60 usages in total).
- New column: `videos.playable_at` (nullable timestamp). Set when the first quality is ready.
- `isPublic()` and `scopePublished()` look at this column. The `$wasPublic` calculation in `VideoObserver::updated` is computed with the same function from the original values instead of duplicating `isPublic()` logic, so it's managed in one place.
- Subscriber notifications go out the moment the video first becomes watchable. This works correctly on its own through `isPublic`.
- Migration: `playable_at = updated_at` for existing `ready` videos.

**Events**
- `job.rendition_ready` is added to `HandleTranscoderEvent`.
- `ApplyTranscodingUpdate`: when `rendition_ready` arrives, `processed_file_path` (master) and `playable_at` (on the first one) are written. The status stays `processing` and the percentage keeps advancing. When `completed` arrives it becomes `ready` as before and the raw file is deleted; in addition, the old `jobId` folder is deleted.
- The existing guard (ignore incoming events if `transcode_status === Ready`) stays as is.

**Player**
- hls.js reads `master.m3u8` once when the page opens. Qualities added while the video is being watched don't appear in that session; they appear after a page reload. This is an intentional simplification.
- If desired, a "new quality available" notification could later be sent to the player through a broadcast channel like `StudioVideoChanged`. This isn't required.

**Studio**
- A status text like "Processing 40% · 360p ready, watchable" can be shown. The `renditions_done/total` data comes with the event.

### Migration (zero downtime)

1. The service starts reading the new queues. Jobs in the old format (without a preparation stage) can still be processed the old way for a while.
2. `playable_at` and the new event are added to Laravel. Old events continue to be processed.
3. The service switches to the preparation + quality jobs structure.
4. The old single-process path is removed.

### Tests

- Service (with the Redis setup under `test/`): the preparation job produces the right number of quality jobs; 360p goes to the `high` queue; two transcoders process different qualities of the same video at the same time; the master playlist contains the finished qualities; the video still completes when one quality is exhausted; cancellation stops all quality jobs.
- Unit test for `buildMasterPlaylist`.
- Laravel: `rendition_ready` → `playable_at` is set, the video appears in public lists, the subscriber notification goes out once; `completed` → the old folder is deleted.
- End-to-end (`e2e.test.js`): a short video with real FFmpeg, separate quality processes, and the generated HLS is playable (`ffprobe master.m3u8`).

---

## Step 3: Splitting into time chunks

> **Status: implemented.** Only the transcoding service and offline download changed; Laravel's event protocol stayed the same.

With step 2, a video could be spread across at most "number of qualities" transcoders (usually 4). Now the video is split into time chunks (`CHUNK_SECONDS`, default 60 s) and each chunk × quality is a separate work unit:

- Chunk boundaries are multiples of the segment duration (60 s = 10 × 6 s). Each chunk's timestamps (`-output_ts_offset`) and segment numbers (`-start_number`) start from its position in the video; segments are concatenated without re-encoding.
- Each quality's `index.m3u8` is written when its last chunk finishes, by concatenating the chunks' segment lists (kept in Redis).
- If a quality fails, its remaining chunks aren't processed; if the job is already settled (failed / cancelled), the remaining units are skipped.

Three problems came up during implementation and were solved differently from the plan:

- **Audio:** Encoding each chunk's audio separately caused audible ~40 ms gaps at chunk boundaries because of the priming frames the AAC encoder adds at the start (measured). Audio is now encoded once, as a single piece, into a separate playlist shared by all qualities (`audio/index.m3u8`, an `EXT-X-MEDIA` audio group in the master playlist). This is the same structure large platforms use, and it also removed the need to encode audio separately for each quality. Offline download fetches the audio playlist along with the quality and creates a small master playlist combining the two.
- **B-frames:** With B-frame encoding, the decode timestamp (DTS) of each chunk's first frames falls behind the last frame of the previous chunk. When a video is split into more than one chunk, B-frames are disabled (`-bf 0`; slightly higher bitrate for the same quality). Short single-chunk videos aren't affected.
- **Downloading the source:** In S3 mode, if every unit downloaded the whole source, a long video would be downloaded dozens of times. FFmpeg is given a time-limited signed URL instead, and each unit reads only the bytes of its own chunk.

Verification: tests with real FFmpeg check that chunked output has no dropped or duplicated frames (7 s × 30 fps = 210 frames), no gaps in video or audio, and that audio and video start together; in the browser, hls.js played the video from start to finish without stalling while switching qualities at chunk boundaries.

---

## Growing capacity (independent of all steps)

- **Horizontal scaling**: Every new transcoder connected to the same Redis adds capacity. On a single machine use `docker compose up -d --scale transcoder=N`; in production, separate servers. Each instance must have a different `CONSUMER_NAME` (the default `hostname-pid` already is).
- **Measuring queue depth**: A `/metrics` endpoint can be added to the service (`XINFO GROUPS` → `lag` and pending job count). This number is the basis for autoscaling (starting new transcoders as the queue grows).
- **`CONCURRENCY` setting**: After step 2, a slot processes a single quality, so CPU usage per job drops. The number of slots can be raised up to about 1/4 of the core count; tune it by measuring.
- **GPU (NVENC)**: Several times more jobs on the same machine. Consumer cards have a concurrent session limit (5–8 depending on the driver); choose `CONCURRENCY` accordingly.

## Recommended order

1. **Step 1**: Small, low risk, and solves the most common problem (one user blocking the queue).
2. **Step 2**: First the `playable_at` separation (Laravel), then the service changes.
3. **`/metrics`**: To decide with data when to add machines.
4. **Step 3**: Only if the need arises.

---

<a id="turkce"></a>

# Ölçeklenebilir video işleme planı

[English](#english) · **Türkçe**

Amaç: Çok sayıda kullanıcı aynı anda video yüklediğinde hiçbirinin uzun süre beklememesi, kapasite eklendikçe sistemin doğrusal olarak büyümesi.

Plan üç adımdan oluşur. Her adım tek başına çalışır ve bir sonrakinin ön koşuludur, ama sonrakini zorunlu kılmaz.

| Adım | Ne çözer | Değişen yer | Büyüklük |
|---|---|---|---|
| 1. Kanal başına adil sıra | Bir kullanıcının çok sayıda yüklemesi diğerlerini bekletmez | Laravel | Küçük |
| 2. Her kalite ayrı iş | Bir video birden fazla dönüştürücüde paralel işlenir; düşük kalite önce izlenebilir | Servis + Laravel | Orta |
| 3. Zaman parçalarına bölme | Uzun videolar da dakikalar içinde hazır olur | Servis (+ çevrimdışı indirme) | Büyük |

---

## Bugünkü durum

```mermaid
flowchart LR
    L["Laravel<br/>SubmitVideoForTranscoding"] -->|XADD| S[("transcode:jobs<br/>Redis Stream")]
    S -->|XREADGROUP| W1["Dönüştürücü 1<br/>CONCURRENCY yuva"]
    S -->|XREADGROUP| W2["Dönüştürücü 2"]
    W1 -->|tek FFmpeg: tüm kaliteler| M[("media bucket")]
    W1 -->|olaylar| E[("transcode:events")]
    E --> LL["transcoder:listen"]
```

**İyi olanlar (korunacak):**
- Redis Streams tüketici grubu: her iş tek bir dönüştürücüye gider, makine ekledikçe kapasite artar.
- Çöken dönüştürücünün işi `XAUTOCLAIM` ile başkasına geçer; uzun işler `touch` ile sinyal verir.
- İptal, pub/sub ile bütün örneklere duyurulur.

**Sınırlar:**
1. Kuyruk yalnızca geliş sırasına bakar. 50 video yükleyen bir kanal bütün yuvaları doldurur.
2. Bir video, bütün kaliteleriyle tek FFmpeg sürecinde işlenir ([ffmpeg.js](../services/transcoder/src/ffmpeg.js) `buildHlsArgs`). Uzun bir video tek bir yuvayı saatlerce tutar; boştaki dönüştürücüler o videoya yardım edemez.
3. Video ancak bütün kaliteler bitince izlenebilir. Görünürlük `processing_percentage === 100` koşuluna bağlı ([Video.php](../apps/web/app/Models/Video.php) `isPublic`, `scopePublished`, [VideoObserver.php](../apps/web/app/Observers/VideoObserver.php)).

---

## Adım 1: Kanal başına adil sıra

> **Durum: uygulandı.** Ayar: `TRANSCODER_PER_CHANNEL_LIMIT` (apps/web/.env). Kod: `SubmitVideoForTranscoding`, `ApplyTranscodingUpdate`, `VideoObserver::deleted`, `videos:sync-transcoding`. Ek olarak, işlenirken silinen bir video da kanalın yerini boşaltır.

### Fikir

Adaleti dönüştürücüde değil, **Laravel'de, işi kuyruğa yazmadan önce** sağlamak. Her kanalın Redis kuyruğunda aynı anda en fazla `N` videosu bulunur (öneri: `N = 1`). Fazlası veritabanında `pending` olarak bekler. Kanalın bir videosu bitince (ya da başarısız olunca) sıradaki `pending` video kuyruğa yazılır.

Redis kuyruğu yine geliş sırasıyla işler. Ama her kanalın kuyrukta en fazla `N` işi olduğu için sıra kendiliğinden kanallar arasında dönüşümlü ilerler:

```
Kanal A 10 video, Kanal B 1 video, Kanal C 1 video yükledi (N = 1):

Redis kuyruğu:  A1  B1  C1          ← her kanaldan bir tane
DB'de bekleyen: A2 … A10
A1 bitince A2 kuyruğa girer:  B1  C1  A2
```

Neden dönüştürücüde değil: Redis Streams'te bir mesajı "atlayıp sonra okumak" yoktur. Dönüştürücü, sınırı aşan bir kanalın işini alırsa onu yeniden kuyruğa yazmak zorunda kalır; bu da sırayı ve deneme sayılarını karıştırır. Laravel ise kanalın hangi videolarının işlendiğini zaten veritabanında biliyor (`transcode_status`).

### Değişiklikler

- **`config/transcoding.php`**: `per_channel_limit` (env: `TRANSCODE_PER_CHANNEL_LIMIT`, varsayılan 1).
- **`SubmitVideoForTranscoding`**:
  - Kanal için bir kilit alınır (`Cache::lock("transcode:channel:{id}", 10)`). Böylece aynı anda biten iki yükleme sınırı birlikte aşamaz.
  - Kilit içinde kanalın `queued` ve `processing` durumundaki video sayısı sayılır. Sayı sınırdaysa video `pending` kalır ve iş biter. Değilse bugünkü gibi `queued` yapılıp kuyruğa yazılır.
- **Yeni action: `SubmitNextPendingVideo(Channel $channel)`**: Kanalın en eski `pending` videosunu (`created_at` sırasıyla) bulup `SubmitVideoForTranscoding` ile gönderir.
- **`ApplyTranscodingUpdate`**: `complete` ve `fail` sonrasında `SubmitNextPendingVideo` çağrılır. İptal de `fail` yolundan geçtiği için onu da kapsar.
- **Güvenlik ağı**: `transcoder:sync` (zamanlanmış görev) bir de şunu yapar: sınırın altında olduğu hâlde `pending` videosu bulunan kanalları bulur ve onları gönderir. Bir olay kaybolsa bile sıra takılı kalmaz.
- **Arayüz**: `pending` ve `queued` stüdyoda bugün de "sırada" gibi gösteriliyor; değişiklik gerekmiyor. İsterseniz "Sırada (önünüzde 3 video)" gibi bir bilgi sonradan eklenebilir.

### Testler

- Aynı kanaldan 3 yükleme: yalnızca 1 tanesi kuyruğa yazılır, 2'si `pending` kalır.
- İki farklı kanal: ikisi de kuyruğa yazılır.
- `completed` olayı gelince sıradaki `pending` video kuyruğa yazılır. `failed` ve `canceled` için de aynısı geçerli.
- Kayıp olay senaryosu: `transcoder:sync` takılan kanalı bulup gönderir.

---

## Adım 2: Her kalite ayrı bir iş

> **Durum: uygulandı.** Plandan farklar: `master.m3u8` `CODECS` içermez (kodlayıcının seçtiği profil seviyesi tahmin edilmez; oynatıcılar bu alan olmadan da açar). İşlenirken iptal edilen video `playable_at` dolu kalabilir. Geçişte, eski biçimde (`hls/` köküne) yazan bir iş tamamlanırsa onun kalite klasörleri silinmez.

### Fikir

Bugün bir video = bir iş = bir FFmpeg süreci. Yeni yapıda bir video iki aşamada işlenir:

1. **Hazırlık işi** (kısa): Kaynak `ffprobe` ile incelenir, küçük resim çıkarılır, kaliteler seçilir. Her kalite için ayrı bir **kalite işi** kuyruğa yazılır.
2. **Kalite işleri** (uzun): Her biri tek bir kaliteyi (örneğin yalnızca 720p) üretip yükler. Farklı dönüştürücüler aynı videonun farklı kalitelerini **aynı anda** işler.

En düşük kalite (360p) en hızlı biter. Biter bitmez video izlenebilir olur, diğer kaliteler oynatıcıya sonradan eklenir.

```mermaid
flowchart TD
    L["Laravel"] -->|XADD| J[("transcode:jobs")]
    J --> P["Hazırlık işi<br/>ffprobe · küçük resim · kalite seçimi"]
    P -->|360p önce| TH[("transcode:tasks:high")]
    P -->|720p, 1080p| TL[("transcode:tasks")]
    TH --> W1["Dönüştürücü A<br/>360p"]
    TL --> W2["Dönüştürücü B<br/>720p"]
    TL --> W3["Dönüştürücü C<br/>1080p"]
    W1 --> M[("media/…/hls/&lt;jobId&gt;/360p")]
    W2 --> M
    W3 --> M
    W1 & W2 & W3 -->|"kalite bitti → master.m3u8 yeniden yazılır"| E[("transcode:events")]
    E --> LL["Laravel: ilk kalite → izlenebilir<br/>son kalite → tamamlandı"]
```

### Neden mümkün

Kalitelerin oynatıcıda sorunsuz geçiş yapabilmesi için anahtar karelerin hizalı olması gerekir. Bugünkü komut bunu `-force_key_frames expr:gte(t,n_forced*6)` ile zaman tabanlı yapıyor, yani hizalama tek bir FFmpeg sürecine bağlı değil. Kaliteler ayrı süreçlerde aynı ayarla üretilse de segment sınırları aynı yerlere düşer.

### Servis tarafı değişiklikleri (services/transcoder)

**Kuyruklar**
- `transcode:jobs`: Laravel'in yazdığı kuyruk aynen kalır. Bundan sonra hazırlık işlerini taşır.
- `transcode:tasks:high` / `transcode:tasks`: kalite işleri. Her dönüştürücü önce `high` kuyruğuna engellemeden bakar, boşsa ikisini birden `BLOCK` ile bekler. Böylece kuyruk ne kadar dolu olursa olsun her videonun 360p'si öne geçer ve kullanıcılar videolarını erken izler.
- Kalite işinin alanları: `job_id`, `external_id`, `input`, `output_dir`, `rendition` (JSON: ad, yükseklik, bit hızları), `source` (JSON: süre, boyut, ses var mı).

**İş durumu (Redis hash'leri)**
- `transcode:job:<id>` bugünkü gibi kalır. Yeni alanlar: `renditions_total`, `renditions_done`.
- `transcode:job:<id>:renditions`: her kalitenin durumu ve ilerlemesi (`720p` → `{status, progress, attempts}`).
- Genel ilerleme, kalitelerin piksel sayısına göre ağırlıklı ortalamadır. 1080p, 360p'den yaklaşık 9 kat ağır olduğundan basit ortalama yanıltıcı olur.

**FFmpeg**
- `buildHlsArgs` tek kalite üretecek şekilde sadeleşir: `split` ve `var_stream_map` kalkar; çıktı `<outputDir>/<rendition>/index.m3u8` olur. Ses her kaliteye ayrı kodlanır; bu ucuz bir işlem.
- **Ana oynatma listesi (`master.m3u8`) artık servis tarafından yazılır**, FFmpeg tarafından değil. Yeni bir `buildMasterPlaylist(renditions, source)` fonksiyonu, biten kaliteler için `BANDWIDTH`, `RESOLUTION` ve `CODECS` satırlarını üretir.
- Her kalite bittiğinde `master.m3u8` o ana kadar biten kalitelerle yeniden yazılır. İki kalite aynı anda biterse yarış olmaması için biten kaliteler kümesi Redis'e atomik olarak (`SADD` + okuma, `MULTI` içinde) yazılır ve liste bu kümeden üretilir. Son yazan her zaman en güncel kümeyi görür.

**Çıktı klasörü sürümlü olur**
- Bugün yeniden işlemede aynı `hls/` klasörünün üzerine yazılıyor ve eski dosyalar `#deleteStale` ile siliniyor. Kaliteler ayrı ayrı yüklenince bu yöntem, izleyicinin eski ve yeni dosyaları karışık görmesine yol açar.
- Yeni yol: `…/videos/<id>/hls/<jobId>/`. Her dönüştürme kendi klasörüne yazar. Laravel tamamlanma olayını alınca eski `jobId` klasörünü siler. `#deleteStale` kalkar.

**Yeni olay: `job.rendition_ready`**
- Alanlar: `{rendition, playlist (master yolu), renditions_done, renditions_total}`.
- `job.completed`, son kalite bittiğinde bugünkü `result` biçimiyle gönderilir. Bu sayede Laravel'in tamamlanma mantığı neredeyse aynı kalır.

**Hata ve iptal**
- Deneme sayısı (`MAX_ATTEMPTS`) kalite işi başına tutulur.
- **En az bir kalite başarılıysa video yine "hazır" olur**, eksik kalite loglanır. Bütün kaliteler başarısız olursa iş başarısız sayılır. Kullanıcı açısından 1080p'nin eksik olması, videonun hiç açılmamasından iyidir.
- İptal mesajı bugün olduğu gibi `jobId` taşır. Dönüştürücüler o işe ait bütün kalite işlerini durdurur; bunun için `active` haritası `jobId → [AbortController]` olur.

**Kaynak dosyanın indirilmesi**
- Her kalite işi kaynağı ayrıca indirir. 4 kalite, kaynağın 4 kez indirilmesi demek. SeaweedFS aynı ağda olduğu için bu kabul edilebilir.
- Sonraki iyileştirme: FFmpeg'e indirme yerine imzalı bir URL vermek (`-i https://…`). FFmpeg okurken akış hâlinde çeker, diske hiç yazılmaz.

### Laravel tarafı değişiklikleri (apps/web)

**İzlenebilirliği "yüzde 100"den ayırmak.** Bu adımın en çok yere dokunan kısmı bu. `processing_percentage === 100` bugün "izlenebilir" anlamında kullanılıyor (`isPublic`, `scopePublished`, `VideoObserver`, stüdyo bileşenleri; toplam yaklaşık 60 kullanım).
- Yeni sütun: `videos.playable_at` (nullable timestamp). İlk kalite hazır olunca doldurulur.
- `isPublic()` ve `scopePublished()` bu sütuna bakar. `VideoObserver::updated` içindeki `$wasPublic` hesabı da `isPublic()` mantığını tekrar etmek yerine orijinal değerlerden aynı fonksiyonla hesaplanır, böylece tek yerden yönetilir.
- Abonelere bildirim, videonun ilk kez izlenebilir olduğu anda gider. Bu davranış `isPublic` üzerinden kendiliğinden doğru çalışır.
- Migration: mevcut `ready` videolar için `playable_at = updated_at`.

**Olaylar**
- `HandleTranscoderEvent`'e `job.rendition_ready` eklenir.
- `ApplyTranscodingUpdate`: `rendition_ready` geldiğinde `processed_file_path` (master) ve `playable_at` yazılır (ilkinde). Durum `processing` olarak kalır, yüzde ilerlemeye devam eder. `completed` geldiğinde bugünkü gibi `ready` olur ve ham dosya silinir; ek olarak eski `jobId` klasörü de silinir.
- Bugünkü koruma (`transcode_status === Ready` ise gelen olayı yok say) aynen kalır.

**Oynatıcı**
- hls.js, `master.m3u8` dosyasını sayfa açılırken bir kez okur. Video izlenirken eklenen yeni kaliteler o oturumda görünmez, sayfa yenilenince görünür. Bu bilinçli bir sadelik.
- İstenirse ileride, `StudioVideoChanged` gibi bir yayın kanalıyla oynatıcıya "yeni kalite var" bildirimi gönderilebilir. Bu şart değil.

**Stüdyo**
- "İşleniyor %40 · 360p hazır, izlenebilir" gibi bir durum metni gösterilebilir. `renditions_done/total` verisi olay ile geliyor.

### Geçiş (sıfır kesinti)

1. Servise yeni kuyrukların okunması eklenir. Eski biçimdeki işler (hazırlık aşaması olmayan) bir süre daha eski yolla işlenebilir.
2. Laravel'e `playable_at` ve yeni olay eklenir. Eski olaylar da işlenmeye devam eder.
3. Servis hazırlık + kalite işleri yapısına geçirilir.
4. Eski tek süreçli yol kaldırılır.

### Testler

- Servis (`test/` altındaki Redis düzeneği ile): hazırlık işi doğru sayıda kalite işi üretir; 360p `high` kuyruğuna gider; iki dönüştürücü aynı videonun farklı kalitelerini aynı anda işler; master listesi biten kaliteleri içerir; bir kalite tükenince video yine tamamlanır; iptal bütün kalite işlerini durdurur.
- `buildMasterPlaylist` için birim testi.
- Laravel: `rendition_ready` → `playable_at` dolar, video herkese açık listelerde görünür, abone bildirimi bir kez gider; `completed` → eski klasör silinir.
- Uçtan uca (`e2e.test.js`): gerçek FFmpeg ile kısa bir video, ayrı kalite süreçleri, üretilen HLS'in oynatılabilir olması (`ffprobe master.m3u8`).

---

## Adım 3: Zaman parçalarına bölme

> **Durum: uygulandı.** Yalnızca dönüştürme servisi ve çevrimdışı indirme değişti; Laravel'in olay protokolü aynı kaldı.

Adım 2 ile bir video en fazla "kalite sayısı" kadar dönüştürücüye dağılabiliyordu (genelde 4). Artık video zaman parçalarına (`CHUNK_SECONDS`, varsayılan 60 sn) bölünür ve her parça × kalite ayrı bir iş birimidir:

- Parça sınırları segment süresinin katıdır (60 sn = 10 × 6 sn). Her parçanın zaman damgaları (`-output_ts_offset`) ve segment numaraları (`-start_number`) videodaki yerinden başlar; segmentler yeniden kodlanmadan uç uca eklenir.
- Her kalitenin `index.m3u8` dosyası, son parçası bitince parçaların segment listelerinin (Redis'te tutulur) uç uca eklenmesiyle yazılır.
- Kalite başarısızsa kalan parçaları işlenmez; iş sonuçlanmışsa (başarısız / iptal) kalan birimler atlanır.

Uygulama sırasında çıkan ve plandan farklı çözülen üç sorun:

- **Ses:** Her parçanın sesini ayrı kodlamak, AAC kodlayıcısının başa eklediği ısınma çerçeveleri yüzünden parça sınırlarında ~40 ms'lik duyulabilir kesintiler yarattı (ölçüldü). Ses artık tek parça halinde bir kez kodlanıyor ve bütün kalitelerin paylaştığı ayrı bir listede (`audio/index.m3u8`, ana listede `EXT-X-MEDIA` ses grubu). Bu, büyük platformların da kullandığı yapı; sesin her kalite için ayrı ayrı kodlanmasını da ortadan kaldırdı. Çevrimdışı indirme, kalitenin yanında ses listesini de indirip ikisini birleştiren küçük bir ana liste oluşturuyor.
- **B-kareler:** B-kareli kodlamada her parçanın ilk karelerinin çözme zamanı (DTS) bir önceki parçanın son karesinin gerisine düşüyor. Video birden fazla parçaya bölündüyse B-kare kapatılıyor (`-bf 0`; aynı kalite için biraz daha yüksek bit hızı). Tek parçalık kısa videolar etkilenmiyor.
- **Kaynağın indirilmesi:** S3 kipinde her birim kaynağı baştan sona indirseydi uzun bir video onlarca kez indirilirdi. FFmpeg'e süreli, imzalı bir adres veriliyor; her birim yalnızca kendi parçasının baytlarını okuyor.

Doğrulama: gerçek FFmpeg ile parçalı çıktıda kare kaybı / tekrarı olmadığı (7 sn × 30 fps = 210 kare), görüntüde ve seste boşluk olmadığı, ses ile görüntünün aynı anda başladığı test ediliyor; tarayıcıda hls.js ile parça sınırlarında kalite değiştirerek baştan sona takılmadan oynatıldı.

---

## Kapasiteyi büyütmek (bütün adımlardan bağımsız)

- **Yatay ölçekleme**: Aynı Redis'e bağlanan her yeni dönüştürücü kapasite ekler. Tek makinede `docker compose up -d --scale transcoder=N`; gerçek ortamda ayrı sunucular. Her örneğin `CONSUMER_NAME` değeri farklı olmalı (varsayılan `hostname-pid` zaten öyle).
- **Kuyruk derinliğini ölçmek**: Servise `/metrics` ucu eklenebilir (`XINFO GROUPS` → `lag` ve bekleyen iş sayısı). Bu sayı otomatik ölçeklemenin (kuyruk uzayınca yeni dönüştürücü açmak) temelidir.
- **`CONCURRENCY` ayarı**: Adım 2'den sonra bir yuva tek bir kalite işlediği için iş başına CPU kullanımı düşer. Yuva sayısı çekirdek sayısının yaklaşık 1/4'üne kadar artırılabilir; ölçerek ayarlanmalı.
- **Ekran kartı (NVENC)**: Aynı makinede birkaç kat daha fazla iş. Tüketici kartlarının eşzamanlı oturum sınırı var (sürücüye göre 5–8); `CONCURRENCY` buna göre seçilmeli.

## Önerilen sıra

1. **Adım 1**: Küçük, riski düşük ve en sık görülecek sorunu (tek kullanıcının kuyruğu kilitlemesi) çözüyor.
2. **Adım 2**: Önce `playable_at` ayrımı (Laravel), sonra servis değişiklikleri.
3. **`/metrics`**: Ne zaman makine ekleneceğine veriyle karar vermek için.
4. **Adım 3**: Yalnızca ihtiyaç doğarsa.
