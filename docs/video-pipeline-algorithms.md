<a id="english"></a>

# The video upload and processing pipeline: is it an algorithm?

**English** · [Türkçe](#turkce)

Calling the whole system "an algorithm" isn't quite accurate. A better description is a **distributed pipeline that brings many algorithms together**.

## Why the whole thing isn't an algorithm

By the classic definition, an algorithm is a single method that turns a given input into an output through a finite number of clearly defined steps. This system doesn't fit that definition in several ways:

- **It has no single executor.** The browser, Laravel, the queue worker, Redis, the Node transcoder and SeaweedFS run concurrently as separate processes.
- **The order and timing of steps aren't known in advance.** Network drops, service crashes, and delayed or out-of-order events change the flow.
- **Some parts never finish.** `transcoder:listen` and the transcoder worker are loops that listen forever, so the "finiteness" requirement of an algorithm isn't met.
- The system's real job isn't computation but **coordination**: who tries what, when, and how many times.

More accurate terms for the whole are **architecture**, **workflow / pipeline** or **protocol** (the resumable upload agreement between browser and server is a protocol).

## The real algorithms inside

The individual parts, however, can comfortably be called algorithms:

| Algorithm / technique | Where | What it does |
|---|---|---|
| **Chunking** | `sendDirect`, `file.slice` ([useUploadManager.js](../apps/web/resources/js/Composables/useUploadManager.js)) | Splits the file into fixed-size byte ranges |
| **Part size calculation** | `UploadRequest::partSizeBytes` ([UploadRequest.php](../apps/web/app/Http/Requests/ChannelDashboard/UploadRequest.php)) | Satisfies both the minimum 8 MB and maximum 10,000 parts constraints: `max(8MB, ⌈size/10000⌉)` |
| **Exponential backoff** | retry loops | `min(30s, 1s × 2^attempt)`, at most 5 attempts |
| **Resume / send the difference** | `uploaded_parts`, `Upload-Offset` | Compares server state with local state and sends only the missing parts |
| **Mutual exclusion** | `navigator.locks`, `Cache::lock` | Ensures only one process touches the same upload at a time |
| **Quality ladder selection** | `selectRenditions` ([ladder.js](../services/transcoder/src/ladder.js)) | Filters by the short side; never produces a quality higher than the source (no upscaling) |
| **Scaling** | `scaleFilter` ([ladder.js](../services/transcoder/src/ladder.js)) | Preserves the aspect ratio and rounds dimensions to even numbers |
| **Thumbnail timestamp selection** | `buildThumbnailArgs` ([ffmpeg.js](../services/transcoder/src/ffmpeg.js)) | `min(max(duration×0.1, min(1, duration/2)), 30)` |
| **Progress throttling** | `#progressReporter` ([worker.js](../services/transcoder/src/worker.js)) | Notifies Laravel only on a change of at least 5% and at most once every 3 s |
| **Monotonic progress** | `ApplyTranscodingUpdate`, `applyStatus` | Uses `max(old, new)` so out-of-order events can't make the percentage go backwards |
| **Idempotency** | `transcode_job_id` comparison ([ApplyTranscodingUpdate.php](../apps/web/app/Actions/Transcoding/ApplyTranscodingUpdate.php)) | Ignores late events from an earlier attempt |
| **At-least-once delivery + reclaiming** | Redis consumer group, `XACK`, `XAUTOCLAIM` ([queue.js](../services/transcoder/src/queue.js)) | Hands a crashed worker's job over to another worker |

Several of these are implementations of well-known industry patterns:

- The upload side resembles **S3 Multipart Upload** and the **tus resumable upload** protocol.
- The queue side uses the **competing consumers** and **outbox/event stream** patterns.
- The video side follows the standard **ABR (adaptive bitrate) HLS ladder** approach.

## How to describe it

For a report, thesis or CV, you could write:

> "A resumable chunked upload and asynchronous, distributed HLS transcoding pipeline. The system uses exponential backoff, idempotent event processing and adaptive quality selection algorithms."

In short: the whole is a **system**, and each step inside it is an **algorithm**.

---

<a id="turkce"></a>

# Video yükleme ve işleme hattı: bir algoritma mı?

[English](#english) · **Türkçe**

Bütün sisteme "bir algoritma" demek tam doğru olmaz. Doğru ifade, bunun **birçok algoritmayı bir araya getiren dağıtık bir iş hattı (pipeline)** olduğu.

## Neden tamamı bir algoritma sayılmaz

Klasik tanıma göre algoritma, belirli bir girdiyi sonlu sayıda ve açıkça tanımlı adımla bir çıktıya dönüştüren tek bir yöntemdir. Bu sistem bu tanıma birkaç yerden uymuyor:

- **Tek bir yürütücüsü yok.** Tarayıcı, Laravel, kuyruk çalışanı, Redis, Node transcoder ve SeaweedFS ayrı süreçler olarak aynı anda çalışıyor.
- **Adımların sırası ve zamanlaması önceden belli değil.** Ağın kopması, bir servisin çökmesi, olayların gecikmesi ya da sırasız gelmesi akışı değiştiriyor.
- **Bazı parçaları hiç bitmiyor.** `transcoder:listen` ve transcoder worker sürekli dinleyen döngüler. Algoritmanın "sonlu olma" şartı burada sağlanmıyor.
- Sistemin asıl işi hesaplama yapmak değil, **koordinasyon**: kim neyi, ne zaman, kaç kez deneyecek.

Bu yüzden bütün için daha doğru terimler şunlar: **mimari**, **iş akışı / pipeline** ya da **protokol** (tarayıcı ile sunucu arasındaki devam ettirilebilir yükleme anlaşması bir protokoldür).

## İçindeki gerçek algoritmalar

Sistemin parçalarına ise rahatlıkla "algoritma" denebilir:

| Algoritma / teknik | Nerede | Ne yapıyor |
|---|---|---|
| **Parçalama (chunking)** | `sendDirect`, `file.slice` ([useUploadManager.js](../apps/web/resources/js/Composables/useUploadManager.js)) | Dosyayı sabit boyutlu bayt aralıklarına bölüyor |
| **Parça boyutu hesabı** | `UploadRequest::partSizeBytes` ([UploadRequest.php](../apps/web/app/Http/Requests/ChannelDashboard/UploadRequest.php)) | En az 8 MB ve en fazla 10.000 parça kısıtlarını birlikte sağlıyor: `max(8MB, ⌈boyut/10000⌉)` |
| **Üstel geri çekilme (exponential backoff)** | yeniden deneme döngüleri | `min(30s, 1s × 2^deneme)`, en fazla 5 deneme |
| **Devam ettirme / farkı gönderme** | `uploaded_parts`, `Upload-Offset` | Sunucudaki durumla yereldeki durumu karşılaştırıp yalnızca eksik parçaları gönderiyor |
| **Karşılıklı dışlama (mutual exclusion)** | `navigator.locks`, `Cache::lock` | Aynı yüklemeye aynı anda yalnızca bir işlemin dokunmasını sağlıyor |
| **Kalite merdiveni seçimi** | `selectRenditions` ([ladder.js](../services/transcoder/src/ladder.js)) | Kısa kenara göre filtreliyor; kaynaktan daha yüksek kalite üretmiyor (upscale yok) |
| **Ölçekleme** | `scaleFilter` ([ladder.js](../services/transcoder/src/ladder.js)) | En-boy oranını koruyup boyutu çift sayıya yuvarlıyor |
| **Thumbnail anı seçimi** | `buildThumbnailArgs` ([ffmpeg.js](../services/transcoder/src/ffmpeg.js)) | `min(max(süre×0.1, min(1, süre/2)), 30)` |
| **İlerleme seyreltme (throttling)** | `#progressReporter` ([worker.js](../services/transcoder/src/worker.js)) | Laravel'e yalnızca en az %5 değişim olduğunda ve en fazla 3 sn'de bir bildirim gönderiyor |
| **Monoton ilerleme** | `ApplyTranscodingUpdate`, `applyStatus` | `max(eski, yeni)` ile sırasız gelen olayların yüzdeyi geri düşürmesini engelliyor |
| **İdempotentlik (tekrara dayanıklılık)** | `transcode_job_id` karşılaştırması ([ApplyTranscodingUpdate.php](../apps/web/app/Actions/Transcoding/ApplyTranscodingUpdate.php)) | Eski bir denemeden gelen geç olayları yok sayıyor |
| **En az bir kez teslim (at-least-once) + devralma** | Redis consumer group, `XACK`, `XAUTOCLAIM` ([queue.js](../services/transcoder/src/queue.js)) | Çöken bir worker'ın işini başka bir worker'a geçiriyor |

Bunların bir kısmı sektörde bilinen kalıpların uygulamaları:

- Yükleme tarafı **S3 Multipart Upload** ile **tus resumable upload** protokolüne benziyor.
- Kuyruk tarafı **competing consumers** ve **outbox/event stream** kalıplarını kullanıyor.
- Video tarafı standart **ABR (adaptive bitrate) HLS ladder** yaklaşımını izliyor.

## Nasıl ifade edebilirsin

Bir rapor, tez ya da CV için şöyle yazılabilir:

> "Devam ettirilebilir parçalı yükleme ve asenkron, dağıtık HLS dönüştürme hattı. Sistem üstel geri çekilme, idempotent olay işleme ve uyarlamalı kalite seçimi algoritmalarını kullanır."

Kısacası bütün bir **sistem**, içindeki adımların her biri ise birer **algoritma**.
