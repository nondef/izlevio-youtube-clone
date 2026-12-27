<a id="english"></a>

# Video upload and processing flow

**English** · [Türkçe](#turkce)

This project splits videos into pieces at two separate stages:

| Stage | Split by | Purpose |
|---|---|---|
| File upload | Usually 8 MiB on the direct path; at most about 5 MiB on the proxy path | Send a large file and resume after an interruption |
| Video processing | About 6 seconds by default | Produce HLS playback segments in different qualities |

Sizes and durations depend on configuration. In the current code, the upload parts of a single video are sent sequentially.

## End-to-end flow

```mermaid
flowchart TD
    A["User selects an MP4"] --> B["File name and size are validated"]
    B --> C["Laravel creates an upload session"]
    C --> D{"Storage path"}

    D -->|Direct · S3 / SeaweedFS| E["File is split into parts, usually 8 MiB"]
    E --> F["Laravel issues a signed URL for each part"]
    F --> G["Browser sends the part directly to storage"]
    G --> H{"Have all parts arrived?"}
    H -->|No| F
    H -->|Yes| I["Laravel checks the part count and total size"]
    I --> J["Storage assembles the parts into a single MP4"]

    D -->|Proxy · Local disk| K["File is split into parts of at most ~5 MiB"]
    K --> L["Browser sends the part to Laravel with Upload-Offset"]
    L --> M["Laravel validates the offset and appends to the file"]
    M --> N{"Is the file complete?"}
    N -->|No| L
    N -->|Yes| O["Temporary file is moved to the raw MP4 path"]

    J --> P["MP4 content type is checked"]
    O --> P
    P --> Q["Video record is created · pending · private"]
    Q --> R["Laravel queue · SubmitVideoForTranscoding"]
    R --> S["Job ID is stored · queued"]
    S --> T["Job details are written to a Redis Stream"]
    T --> U["Node.js worker picks up the preparation job · processing"]

    U --> V["Raw MP4 is prepared in the workspace"]
    V --> W["ffprobe inspects duration, size, rotation and audio"]
    W --> X["Qualities suited to the source are selected"]
    X --> Y["Thumbnail is generated and uploaded"]
    Y --> Z["Video is split into ~60 s chunks · work units are written for audio and each chunk × quality · audio and the lowest quality get priority"]
    Z --> AA["Idle workers process units concurrently · the source is read chunk by chunk from a signed URL"]
    AA --> AB["FFmpeg produces a single quality of one chunk (video only, H.264) or the full audio (AAC) as ~6 s HLS segments"]
    AB --> AC["Segments are uploaded · if this is the quality's last chunk, its playlist is assembled and master.m3u8 is rewritten"]
    AC --> AD{"Last unit?"}
    AD -->|No| AE["rendition_ready event · video is watchable at the first quality (playable_at)"]
    AE --> AA
    AD -->|Yes| AF["Completion event · ready · 100%"]
    AF --> AG["Raw MP4, temporary files and folders from earlier attempts are cleaned up"]
    AE --> AH{"Is the video public?"}
    AH -->|Yes| AI["Appears in public video lists"]
    AH -->|No| AJ["Stays ready but private"]
    AI --> AK["Player opens master.m3u8"]
    AK --> AL["A quality is chosen and segments are downloaded in order"]
    AL --> AM["Video plays"]
```

## Resuming after interruptions and tracking status

```mermaid
flowchart TD
    A["Upload in progress"] --> B["File is stored in IndexedDB"]
    A --> C["Upload details are stored in localStorage"]

    A --> D{"Type of interruption"}
    D -->|Temporary network error| E["Part is retried with increasing delays"]
    E --> F{"Did it succeed?"}
    F -->|Yes| G["Move on to the next part"]
    F -->|Retries exhausted| H["Error shown · Resume"]

    D -->|Page reloaded or tab closed| I["Site is reopened"]
    I --> J["Stored file and upload ID are restored"]
    H --> J
    J --> K["Current upload state is fetched from Laravel"]
    K --> L{"Upload path"}
    L -->|Direct| M["Parts already in storage are skipped"]
    L -->|Proxy| N["Resume from the offset reported by the server"]
    M --> G
    N --> G

    O["Node.js is processing the video"] --> P["Progress and result events are written to Redis"]
    P --> Q["Laravel transcoder:listen applies the events"]
    Q --> R["Live status is pushed to the browser via Reverb"]
    R --> S["Upload panel and content list are updated"]

    T["Browser fallback status polling"] --> S
    U["5-minute server sync"] --> Q

    O --> V{"Processing result"}
    V -->|Success| W["ready · Ready to watch"]
    V -->|Error| X["failed · Raw MP4 is kept"]
    X --> Y["Retry"]
    Y --> Z["Queued again with a new job ID"]
    Z --> O
```

## Key details

- On the direct path, video data never passes through PHP; Laravel handles the session, authorization, URL signing and completion. Signed part URLs are valid for 60 minutes.
- The proxy path is used when `RAW_VIDEO_DISK=local`. The part size may be reduced to fit PHP's `post_max_size`.
- Upload parts are byte ranges of the file; they don't need to be playable on their own. HLS segments, on the other hand, are produced for playback.
- If the file could be stored in the browser, the upload can resume after a page reload. The transfer stops while the tab is closed and resumes when the site is reopened. Server-side processing that has already started continues independently of the browser.
- Temporary part upload errors are retried up to five times, with delays of roughly 2, 4, 8, 16 and 30 seconds.
- A channel can have at most `TRANSCODER_PER_CHANNEL_LIMIT` (default 1) videos queued or processing in the service at the same time. The rest wait as `pending` and are submitted oldest first when one of the channel's videos finishes, so a channel uploading many videos doesn't hold up others. The service processes up to `CONCURRENCY` videos at once.
- The 1080p, 720p, 480p and 360p rungs are selected based on the source. No quality larger than the source is produced; for vertical videos the short side is used.
- The video is split into time chunks (`CHUNK_SECONDS`, default 60 s; videos shorter than two chunks are not split). Each quality of each chunk is a separate work unit produced by a separate FFmpeg run; units are processed concurrently in different worker slots or different service instances. Chunk boundaries are multiples of the segment duration and keyframes are forced by time, so segment boundaries line up across all qualities and chunks, and the chunks' segments are concatenated without re-encoding. B-frames are disabled when a video is split.
- Audio is encoded once, as a single piece, to AAC and kept in a separate playlist shared by all qualities (`audio/index.m3u8`). The quality playlists contain video only. For offline downloads, the audio playlist is downloaded along with the chosen quality.
- In S3 mode the source is not downloaded; FFmpeg reads only its own chunk from a time-limited signed URL.
- Audio and the lowest quality are written to the priority queue, so every video becomes watchable quickly even when the queue is busy. A video becomes watchable (`playable_at`) once the audio and all chunks of the first quality are ready; other qualities are added to `master.m3u8` as they finish. An open player sees new qualities after a page reload.
- If one chunk of a quality cannot be produced, that quality is skipped and the video completes with the remaining qualities. If the audio or every quality fails, processing fails without waiting for the remaining units.
- Each transcoding run writes to an `hls/<job id>/` folder. A quality's segments are uploaded first and its playlist last. When the job completes, folders from earlier attempts are deleted.
- An upload percentage of 100 means the file transfer is finished. To be ready to watch, the processing stage must also complete.
- When the WebSocket is not connected, the browser polls the status about every 3 seconds; when connected, it polls about every 30 seconds as a fallback. The scheduler also syncs processing states every 5 minutes.
- If processing fails, the raw MP4 is kept. If it succeeds, the raw file is deleted (best effort) and the HLS output is played.
- A video is private when first created. To appear in public lists it needs `is_published=true` and must be watchable (`playable_at` set, i.e. at least one quality is ready); other qualities may still be processing at that point.
- Partial uploads with no progress for a day are cleaned up by the daily `model:prune` task.

## Related code

| Responsibility | File |
|---|---|
| File selection and details form | `apps/web/resources/js/Pages/ChannelDashboard/Upload.vue` |
| Uploading and resuming in the browser | `apps/web/resources/js/Stores/uploadStore.js`, `apps/web/resources/js/Services/uploads/` (`transports.js`) |
| Storing the file in IndexedDB | `apps/web/resources/js/Services/uploads/uploadFileStore.js` |
| Upload session, parts and completion | `apps/web/app/Http/Controllers/ChannelDashboard/Upload/UploadSessionController.php`, `apps/web/app/Actions/Uploads/` |
| Size limits and part sizes | `apps/web/app/Http/Requests/ChannelDashboard/Upload/UploadRequest.php` |
| S3 multipart operations | `apps/web/app/Services/Storage/S3MultipartUploads.php` |
| Submitting the transcoding job from Laravel | `apps/web/app/Jobs/SubmitVideoForTranscoding.php` |
| Writing to the Redis job stream | `apps/web/app/Services/Transcoding/RedisStreamTranscoder.php` |
| Node.js processing flow | `services/transcoder/src/worker.js` |
| FFmpeg commands and HLS generation | `services/transcoder/src/ffmpeg.js` |
| Master playlist (master.m3u8) and assembling quality playlists | `services/transcoder/src/playlist.js` |
| Time chunks and work units | `services/transcoder/src/chunks.js` |
| Quality ladder | `services/transcoder/src/ladder.js` |
| Preparing the source and publishing output | `services/transcoder/src/storage.js` |
| Processing events received by Laravel | `apps/web/app/Console/Commands/ListenTranscoderEvents.php` |
| Applying the processing result to the video record | `apps/web/app/Actions/Transcoding/ApplyTranscodingUpdate.php` |
| HLS playback | `apps/web/resources/js/Pages/Video/Partials/VideoPlayer.vue` |

---

<a id="turkce"></a>

# Video yükleme ve işleme akışı

[English](#english) · **Türkçe**

Bu projede iki ayrı parçalama aşaması vardır:

| Aşama | Parçalama ölçütü | Amaç |
|---|---|---|
| Dosya yükleme | Direct yolunda genellikle 8 MiB; proxy yolunda en fazla yaklaşık 5 MiB | Büyük dosyayı göndermek ve kesintiden sonra devam edebilmek |
| Video işleme | Varsayılan yaklaşık 6 saniye | Farklı kalitelerde HLS oynatma parçaları üretmek |

Boyutlar ve süreler yapılandırmaya göre değişebilir. Tek videonun yükleme parçaları mevcut kodda sırayla gönderilir.

## Baştan sona akış

```mermaid
flowchart TD
    A["Kullanıcı MP4 seçer"] --> B["Dosya adı ve boyutu kontrol edilir"]
    B --> C["Laravel yükleme oturumu oluşturur"]
    C --> D{"Depolama yolu"}

    D -->|Direct · S3 / SeaweedFS| E["Dosya genellikle 8 MiB parçalara bölünür"]
    E --> F["Laravel her parça için imzalı URL verir"]
    F --> G["Tarayıcı parçayı doğrudan depolamaya gönderir"]
    G --> H{"Tüm parçalar ulaştı mı?"}
    H -->|Hayır| F
    H -->|Evet| I["Laravel parça sayısını ve toplam boyutu kontrol eder"]
    I --> J["Depolama parçaları tek MP4 olarak birleştirir"]

    D -->|Proxy · Yerel disk| K["Dosya en fazla yaklaşık 5 MiB parçalara bölünür"]
    K --> L["Tarayıcı parçayı Upload-Offset ile Laravel'e gönderir"]
    L --> M["Laravel konumu doğrular ve dosyanın sonuna ekler"]
    M --> N{"Dosya tamamlandı mı?"}
    N -->|Hayır| L
    N -->|Evet| O["Geçici dosya ham MP4 yoluna taşınır"]

    J --> P["MP4 içerik türü kontrol edilir"]
    O --> P
    P --> Q["Video kaydı oluşturulur · pending · gizli"]
    Q --> R["Laravel kuyruğu · SubmitVideoForTranscoding"]
    R --> S["İş kimliği kaydedilir · queued"]
    S --> T["İş bilgileri Redis Stream'e yazılır"]
    T --> U["Node.js worker hazırlık işini alır · processing"]

    U --> V["Ham MP4 çalışma alanına hazırlanır"]
    V --> W["ffprobe süre, boyut, dönüş ve sesi inceler"]
    W --> X["Kaynağa uygun kaliteler seçilir"]
    X --> Y["Küçük resim oluşturulur ve yüklenir"]
    Y --> Z["Video ~60 sn'lik parçalara bölünür · ses ve her parça × kalite için iş birimi yazılır · ses ve en düşük kalite öncelikli"]
    Z --> AA["Boştaki worker'lar birimleri aynı anda işler · kaynak imzalı adresten parça parça okunur"]
    AA --> AB["FFmpeg bir parçanın tek kalitesini (yalnızca görüntü, H.264) ya da sesin tamamını (AAC) ~6 sn'lik HLS segmentleri olarak üretir"]
    AB --> AC["Segmentler yüklenir · kalitenin son parçasıysa listesi birleştirilir, master.m3u8 yeniden yazılır"]
    AC --> AD{"Son birim mi?"}
    AD -->|Hayır| AE["rendition_ready olayı · ilk kalitede video izlenebilir (playable_at)"]
    AE --> AA
    AD -->|Evet| AF["Tamamlanma olayı · ready · %100"]
    AF --> AG["Ham MP4, geçici dosyalar ve eski denemelerin klasörleri temizlenir"]
    AE --> AH{"Video herkese açık mı?"}
    AH -->|Evet| AI["Genel video listelerinde görünür"]
    AH -->|Hayır| AJ["Gizli olarak hazır kalır"]
    AI --> AK["Oynatıcı master.m3u8 dosyasını açar"]
    AK --> AL["Kalite seçilir ve segmentler sırayla indirilir"]
    AL --> AM["Video oynatılır"]
```

## Kesintiden sonra devam etme ve durum takibi

```mermaid
flowchart TD
    A["Yükleme devam ediyor"] --> B["Dosya IndexedDB'de saklanır"]
    A --> C["Yükleme bilgileri localStorage'da saklanır"]

    A --> D{"Kesinti türü"}
    D -->|Geçici ağ hatası| E["Parça artan bekleme süreleriyle yeniden denenir"]
    E --> F{"Gönderim başarılı mı?"}
    F -->|Evet| G["Sonraki parçaya geçilir"]
    F -->|Denemeler tükendi| H["Hata gösterilir · Devam et"]

    D -->|Sayfa yenilendi veya sekme kapandı| I["Site yeniden açılır"]
    I --> J["Saklanan dosya ve yükleme kimliği alınır"]
    H --> J
    J --> K["Laravel'den güncel yükleme durumu alınır"]
    K --> L{"Yükleme yolu"}
    L -->|Direct| M["Depolamada bulunan parçalar atlanır"]
    L -->|Proxy| N["Sunucunun bildirdiği offset'ten devam edilir"]
    M --> G
    N --> G

    O["Node.js videoyu işliyor"] --> P["İlerleme ve sonuç olayları Redis'e yazılır"]
    P --> Q["Laravel transcoder:listen olayları uygular"]
    Q --> R["Reverb ile tarayıcıya canlı durum gönderilir"]
    R --> S["Yükleme paneli ve içerik listesi güncellenir"]

    T["Tarayıcı yedek durum sorgusu"] --> S
    U["5 dakikalık sunucu senkronizasyonu"] --> Q

    O --> V{"İşleme sonucu"}
    V -->|Başarılı| W["ready · İzlenmeye hazır"]
    V -->|Hata| X["failed · Ham MP4 korunur"]
    X --> Y["Tekrar dene"]
    Y --> Z["Yeni iş kimliğiyle kuyruğa gönderilir"]
    Z --> O
```

## Akışın önemli ayrıntıları

- Direct yolunda video içeriği PHP'den geçmez; Laravel oturumu, yetkiyi, URL imzalamayı ve tamamlamayı yönetir. İmzalı parça adresleri 60 dakika geçerlidir.
- Proxy yolu `RAW_VIDEO_DISK=local` olduğunda seçilir. Parça boyutu PHP'nin `post_max_size` değerine göre küçültülebilir.
- Yükleme parçaları dosyanın bayt aralıklarıdır; tek başlarına oynatılabilir olmaları gerekmez. HLS segmentleri ise oynatma için üretilir.
- Dosya tarayıcıda saklanabilmişse sayfa yenilendikten sonra yükleme sürdürülebilir. Sekme kapalıyken aktarım durur; site yeniden açılınca devam eder. Başlamış sunucu işlemesi tarayıcıdan bağımsız sürer.
- Geçici parça gönderim hataları en fazla beş kez yeniden denenir; beklemeler yaklaşık 2, 4, 8, 16 ve 30 saniyedir.
- Bir kanalın serviste aynı anda en fazla `TRANSCODER_PER_CHANNEL_LIMIT` (varsayılan 1) videosu sırada ya da işlemde olur. Fazlası `pending` bekler ve kanalın bir videosu bitince en eskisinden başlayarak gönderilir; böylece çok video yükleyen bir kanal diğerlerini bekletmez. Servis aynı anda `CONCURRENCY` kadar video işler.
- Kaynağa göre 1080p, 720p, 480p ve 360p basamakları seçilir. Kaynaktan büyük kalite üretilmez; dikey videolarda kısa kenar esas alınır.
- Video zaman parçalarına bölünür (`CHUNK_SECONDS`, varsayılan 60 sn; iki parça boyundan kısa videolar bölünmez). Her parçanın her kalitesi ayrı bir iş birimidir ve ayrı bir FFmpeg çalıştırmasıyla üretilir; birimler farklı worker yuvalarında ya da farklı servis örneklerinde aynı anda işlenir. Parça sınırları segment süresinin katıdır ve anahtar kareler zamana göre zorlanır; segment sınırları bütün kalitelerde ve parçalarda aynı yere düşer, parçaların segmentleri yeniden kodlanmadan uç uca eklenir. Video bölündüyse B-kare kullanılmaz.
- Ses tek parça halinde, bir kez AAC olarak kodlanır ve bütün kalitelerin paylaştığı ayrı bir listede durur (`audio/index.m3u8`). Kalitelerin listelerinde yalnızca görüntü vardır. Çevrimdışı indirmede kalitenin yanında ses listesi de indirilir.
- S3 kipinde kaynak indirilmez; FFmpeg süreli, imzalı bir adresten yalnızca kendi parçasını okur.
- Ses ve en düşük kalite öncelikli kuyruğa yazılır; kuyruk dolu olsa bile her video kısa sürede izlenebilir olur. Video, ses ve ilk kalitenin bütün parçaları hazır olunca izlenebilir (`playable_at`), diğer kaliteler bittikçe `master.m3u8`'e eklenir. Açık oynatıcı yeni kaliteleri sayfa yenilenince görür.
- Bir kalitenin bir parçası üretilemezse o kalite atlanır, video kalan kalitelerle tamamlanır. Ses ya da bütün kaliteler üretilemezse işleme kalan birimleri beklemeden başarısız olur.
- Her dönüştürme `hls/<iş kimliği>/` klasörüne yazar. Bir kalitenin segmentleri önce, oynatma listesi sonra yüklenir. İş tamamlanınca önceki denemelerin klasörleri silinir.
- Yükleme yüzdesinin 100 olması dosya aktarımının bittiğini gösterir. İzlenmeye hazır olmak için işleme aşamasının da tamamlanması gerekir.
- WebSocket bağlı değilken tarayıcı yaklaşık 3 saniyede bir, bağlıyken yedek olarak yaklaşık 30 saniyede bir durum sorar. Scheduler ayrıca 5 dakikada bir işleme durumlarını eşitler.
- İşleme başarısız olursa ham MP4 korunur. Başarılı olursa ham dosya silinmeye çalışılır ve HLS çıktısı oynatılır.
- Video ilk oluşturulduğunda gizlidir. Genel listelerde görünmesi için `is_published=true` ve izlenebilir olması (`playable_at` dolu, yani en az bir kalitesinin hazır olması) gerekir; diğer kaliteler o sırada hâlâ işleniyor olabilir.
- Bir gündür ilerlemeyen yarım yüklemeler günlük `model:prune` göreviyle temizlenir.

## İlgili kod dosyaları

| Sorumluluk | Dosya |
|---|---|
| Dosya seçimi ve ayrıntı formu | `apps/web/resources/js/Pages/ChannelDashboard/Upload.vue` |
| Tarayıcıda yükleme ve devam ettirme | `apps/web/resources/js/Stores/uploadStore.js`, `apps/web/resources/js/Services/uploads/` (`transports.js`) |
| Dosyanın IndexedDB'de saklanması | `apps/web/resources/js/Services/uploads/uploadFileStore.js` |
| Yükleme oturumu, parçalar ve tamamlanma | `apps/web/app/Http/Controllers/ChannelDashboard/Upload/UploadSessionController.php`, `apps/web/app/Actions/Uploads/` |
| Boyut sınırları ve parça boyutları | `apps/web/app/Http/Requests/ChannelDashboard/Upload/UploadRequest.php` |
| S3 multipart işlemleri | `apps/web/app/Services/Storage/S3MultipartUploads.php` |
| Laravel'den dönüştürme işinin gönderilmesi | `apps/web/app/Jobs/SubmitVideoForTranscoding.php` |
| Redis iş stream'ine yazma | `apps/web/app/Services/Transcoding/RedisStreamTranscoder.php` |
| Node.js işleme akışı | `services/transcoder/src/worker.js` |
| FFmpeg komutları ve HLS üretimi | `services/transcoder/src/ffmpeg.js` |
| Ana oynatma listesi (master.m3u8) ve kalite listelerinin birleştirilmesi | `services/transcoder/src/playlist.js` |
| Zaman parçaları ve iş birimleri | `services/transcoder/src/chunks.js` |
| Kalite basamakları | `services/transcoder/src/ladder.js` |
| Kaynak hazırlama ve çıktı yayınlama | `services/transcoder/src/storage.js` |
| Laravel'e gelen işleme olayları | `apps/web/app/Console/Commands/ListenTranscoderEvents.php` |
| İşleme sonucunun video kaydına uygulanması | `apps/web/app/Actions/Transcoding/ApplyTranscodingUpdate.php` |
| HLS oynatma | `apps/web/resources/js/Pages/Video/Partials/VideoPlayer.vue` |
