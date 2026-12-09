<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Contracts\MultipartUploads;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChannelDashboard\UploadRequest;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Channel;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Support\Disks;
use App\Support\WordFilter;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Bir videonun yüklenmesi. Tarayıcı önce bir yükleme oturumu açar, sonra dosyayı
 * parçalar halinde gönderir; sayfa yenilense de bağlantı kopsa da sunucuya ne kadarının
 * ulaştığını sorup kaldığı yerden devam eder. İki yol vardır:
 *
 *  - direct (varsayılan): parçalar imzalı adreslerle doğrudan nesne depolamaya (SeaweedFS)
 *    gider; dosya PHP'den geçmez. Laravel yalnızca yüklemeyi açar, adres imzalar ve
 *    sonunda parçaları birleştirir. Böylece Laravel birden fazla sunucuda çalışabilir.
 *  - proxy: depolama servisi olmadan (RAW_VIDEO_DISK=local) parçalar Laravel'e gelir ve
 *    sunucunun diskinde birleştirilir.
 */
class UploadSessionController extends Controller
{
    private const array ACCEPTED_MIME_TYPES = ['video/mp4', 'application/mp4'];

    /** İmzalı parça adresinin geçerlilik süresi */
    private const PART_URL_TTL_MINUTES = 60;

    public function __construct(private readonly MultipartUploads $multipart) {}

    /** Yükleme oturumu açar */
    public function store(UploadRequest $request, Channel $channel)
    {
        // Bitirilmemiş oturumlar depolamada yer tutar (bkz. config/video.php max_open_uploads).
        // prunable() ile aynı ölçüt: bir gündür ilerlemeyen oturum sayılmaz, zaten silinecek.
        $open = VideoUpload::where('channel_id', $channel->id)
            ->where('updated_at', '>=', now()->subDay())
            ->count();

        if ($open >= config('video.max_open_uploads')) {
            $message = 'Aynı anda en fazla '.config('video.max_open_uploads').' video yükleyebilirsiniz. Süren yüklemeler bitince tekrar deneyin.';

            return response()->json(['message' => $message, 'errors' => ['file' => [$message]]], 422);
        }

        $upload = new VideoUpload([
            'channel_id' => $channel->id,
            'file_name' => $request->validated('file_name'),
            'size' => $request->validated('size'),
        ]);

        if (Disks::rawVideosAreLocal()) {
            $upload->save();
            Storage::disk('local')->put($upload->partialPath(), '');

            return response()->json($this->state($upload), 201);
        }

        $key = 'raw-video-files/'.Str::random(40).'.mp4';

        try {
            $uploadId = $this->multipart->create($key, 'video/mp4');
        } catch (Throwable $e) {
            report($e);
            abort(503, 'Depolama servisine ulaşılamadı. Biraz sonra tekrar deneyin.');
        }

        $upload->fill([
            'storage_key' => $key,
            'storage_upload_id' => $uploadId,
            'part_size' => UploadRequest::partSizeBytes($upload->size),
        ])->save();

        return response()->json($this->state($upload), 201);
    }

    /** Kaldığı yerden devam etmek için: depolamaya / sunucuya ulaşan kısım */
    public function session(Request $request, VideoUpload $upload)
    {
        $this->authorizeUpload($request, $upload);

        return $this->state($upload);
    }

    /** direct: bir parçanın doğrudan depolamaya gönderileceği imzalı adres */
    public function part(Request $request, VideoUpload $upload)
    {
        $this->authorizeUpload($request, $upload);
        abort_unless($upload->isDirect(), 409, 'Bu yükleme parçalarını sunucuya gönderiyor.');

        $partNumber = (int) $request->validate([
            'part_number' => ['required', 'integer', 'min:1', 'max:'.$upload->partsTotal()],
        ])['part_number'];

        $expiresAt = now()->addMinutes(self::PART_URL_TTL_MINUTES);

        // Parça gönderiliyor: yükleme ilerliyor sayılır (yarım yüklemeler temizliği için)
        $upload->touch();

        return [
            'url' => $this->multipart->partUrl($upload->storage_key, $upload->storage_upload_id, $partNumber, $expiresAt),
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /** direct: tüm parçalar depolamada; birleştir, doğrula ve videoyu oluştur */
    public function complete(Request $request, VideoUpload $upload)
    {
        $this->authorizeUpload($request, $upload);
        abort_unless($upload->isDirect(), 409, 'Bu yükleme parçalarını sunucuya gönderiyor.');

        return $this->withLock($upload, function () use ($upload) {
            if (! $this->alreadyMerged($upload)) {
                $parts = $this->multipart->parts($upload->storage_key, $upload->storage_upload_id);

                // İmzalı adres parçanın boyutunu sınırlamaz (S3 imzası Content-Length'i kapsamaz).
                // Beklenenden büyük parça tarayıcımızdan gelmez; yükleme silinir ki depolamada yer tutmasın.
                if ($this->hasOversizedParts($upload, $parts)) {
                    $upload->discard();

                    return $this->sizeMismatch();
                }

                // Eksik parça varsa tarayıcı onları gönderip tekrar dener
                if (count($parts) !== $upload->partsTotal() || array_sum($parts) !== $upload->size) {
                    return response()->json([
                        'message' => 'Bazı parçalar henüz depolamaya ulaşmadı.',
                        'uploaded_parts' => (object) $parts,
                    ], 409);
                }

                $this->multipart->complete($upload->storage_key, $upload->storage_upload_id);
            }

            // Birleştirme parçaları yeniden listeler: denetimden sonra değiştirilen bir parça da
            // dosyaya girebilir. Önceki denemede birleştirilmiş dosya için de son söz dosyanın boyutudur.
            if (Disks::rawVideos()->size($upload->storage_key) !== $upload->size) {
                Disks::deleteQuietly(Disks::rawVideos(), $upload->storage_key);
                $upload->delete();

                return $this->sizeMismatch();
            }

            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($this->multipart->head($upload->storage_key, 4096));

            if (! in_array($mime, self::ACCEPTED_MIME_TYPES, true)) {
                Disks::deleteQuietly(Disks::rawVideos(), $upload->storage_key);
                $upload->delete();

                return $this->notMp4();
            }

            return $this->createVideo($upload, $upload->storage_key);
        });
    }

    /**
     * proxy: bir parçayı alır. "Upload-Offset" başlığı parçanın dosyadaki yeridir ve
     * sunucunun aldığı bayt sayısıyla aynı olmalıdır; değilse 409 ile doğru konum döner.
     */
    public function chunk(Request $request, VideoUpload $upload)
    {
        $this->authorizeUpload($request, $upload);
        abort_if($upload->isDirect(), 409, 'Bu yükleme parçalarını doğrudan depolamaya gönderiyor.');

        $offset = $request->header('Upload-Offset');
        abort_unless(is_numeric($offset), 400, 'Upload-Offset başlığı eksik.');

        return $this->withLock($upload, function () use ($request, $upload, $offset) {
            if ((int) $offset !== $upload->received) {
                return response()->json(['offset' => $upload->received], 409);
            }

            $body = $request->getContent();
            $length = strlen($body);

            if ($length === 0 || $upload->received + $length > $upload->size) {
                return response()->json(['message' => 'Parça dosya boyutuyla uyuşmuyor.', 'offset' => $upload->received], 422);
            }

            if (! $this->appendChunk(Storage::disk('local')->path($upload->partialPath()), $body, $upload->received)) {
                return response()->json([
                    'message' => 'Parça sunucuya kaydedilemedi. Biraz sonra tekrar deneyin.',
                    'offset' => $upload->received,
                ], 507);
            }

            $upload->update(['received' => $upload->received + $length]);

            if (! $upload->isComplete()) {
                return ['offset' => $upload->received];
            }

            $disk = Storage::disk('local');

            if (! in_array((new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($upload->partialPath())), self::ACCEPTED_MIME_TYPES, true)) {
                $upload->discard();

                return $this->notMp4();
            }

            $rawPath = 'raw-video-files/'.Str::random(40).'.mp4';
            $disk->move($upload->partialPath(), $rawPath);

            return $this->createVideo($upload, $rawPath);
        });
    }

    /**
     * proxy: parçayı yarım dosyanın sonuna ekler. Disk dolu ya da yazılamıyorsa yarım yazılan kısım
     * geri alınır ve false döner: "received" ile diskteki dosya hep aynı kalır, tarayıcı aynı parçayı
     * aynı konumdan yeniden gönderir.
     */
    protected function appendChunk(string $path, string $body, int $offset): bool
    {
        $written = @file_put_contents($path, $body, FILE_APPEND);

        if ($written === strlen($body)) {
            return true;
        }

        report(new \RuntimeException("Yükleme parçası diske yazılamadı ({$path}): ".($written === false ? 'yazılamadı' : "{$written} bayt yazıldı")));

        clearstatcache(true, $path);

        if (is_file($path) && filesize($path) > $offset && ($handle = @fopen($path, 'r+'))) {
            ftruncate($handle, $offset);
            fclose($handle);
        }

        return false;
    }

    /** Yüklemeyi iptal eder; ulaşmış parçalar silinir */
    public function cancel(Request $request, VideoUpload $upload)
    {
        $this->authorizeUpload($request, $upload);

        $upload->discard();

        return response()->noContent();
    }

    /** Tarayıcının kaldığı yeri bilmesi için yüklemenin durumu */
    private function state(VideoUpload $upload): array
    {
        if (! $upload->isDirect()) {
            return [
                'id' => $upload->id,
                'mode' => 'proxy',
                'offset' => $upload->received,
                'size' => $upload->size,
                'chunk_size' => UploadRequest::chunkSizeBytes(),
            ];
        }

        return [
            'id' => $upload->id,
            'mode' => 'direct',
            'size' => $upload->size,
            'part_size' => $upload->part_size,
            'parts_total' => $upload->partsTotal(),
            'uploaded_parts' => (object) $this->uploadedParts($upload),
        ];
    }

    /** direct: depolamaya ulaşmış parçalar (parça numarası => bayt) */
    private function uploadedParts(VideoUpload $upload): array
    {
        // Yeni yüklemede depolamaya sorulmaz; henüz parça yok
        if ($upload->wasRecentlyCreated) {
            return [];
        }

        // Birleştirilmiş yükleme depolamada artık yoktur; parçaların hepsi ulaşmış sayılır ki
        // tarayıcı yeniden göndermeden doğrudan bitirsin
        if ($this->alreadyMerged($upload)) {
            return collect(range(1, $upload->partsTotal()))
                ->mapWithKeys(fn (int $part) => [
                    $part => min($upload->part_size, $upload->size - ($part - 1) * $upload->part_size),
                ])
                ->all();
        }

        return $this->multipart->parts($upload->storage_key, $upload->storage_upload_id);
    }

    /**
     * direct: parçalar önceki bir denemede birleştirilmiş mi? Birleştirme geri alınamadığı için
     * sonrasında video kaydedilemezse (ör. veritabanı kesintisi) yükleme bu durumda kalır.
     */
    private function alreadyMerged(VideoUpload $upload): bool
    {
        return Disks::rawVideos()->exists($upload->storage_key);
    }

    private function createVideo(VideoUpload $upload, string $rawPath)
    {
        // Video, ilk dönüştürme denemesi ve yüklemenin silinmesi birlikte olur: arada hata çıkarsa
        // ne yarım video ne de videosu oluşmuş bir yükleme kalır
        $video = DB::transaction(function () use ($upload, $rawPath) {
            $video = $upload->channel->videos()->create([
                // Başlık dosya adından üretilir; kullanıcı yazmadığı için "Engelle" kelimeleri reddedilmez,
                // yıldızlanır (yoksa başlık düzenlenmeden yayınlanınca sitede görünürdü)
                'title' => WordFilter::mask(Str::limit(pathinfo($upload->file_name, PATHINFO_FILENAME), 100, ''), includeBlocked: true),
                'is_published' => false,
                'raw_file_path' => $rawPath,
            ]);

            $video->transcodes()->create();

            $upload->delete();

            return $video;
        });

        // Laravel'in kuyruğu üzerinden servise iletilir; bundan sonrası tarayıcıdan bağımsızdır
        SubmitVideoForTranscoding::dispatch($video->channel_id);

        return response()->json([
            'video' => $video->only('id', 'title', 'description', 'is_published'),
        ], 201);
    }

    /**
     * direct: parça yüklemenin parça boyutundan büyük mü, ya da son parça dosyanın kalanından büyük mü?
     *
     * @param  array<int, int>  $parts  parça numarası => bayt
     */
    private function hasOversizedParts(VideoUpload $upload, array $parts): bool
    {
        $total = $upload->partsTotal();

        foreach ($parts as $number => $bytes) {
            $expected = $number === $total
                ? $upload->size - ($total - 1) * $upload->part_size
                : $upload->part_size;

            if ($number < 1 || $number > $total || $bytes > $expected) {
                return true;
            }
        }

        return false;
    }

    private function sizeMismatch()
    {
        $message = 'Yüklenen dosya bildirilen boyutla uyuşmuyor. Lütfen videoyu yeniden yükleyin.';

        return response()->json([
            'message' => $message,
            'errors' => ['file' => [$message]],
        ], 422);
    }

    private function notMp4()
    {
        return response()->json([
            'message' => 'Yalnızca MP4 videolar yüklenebilir.',
            'errors' => ['file' => ['Yalnızca MP4 videolar yüklenebilir.']],
        ], 422);
    }

    /**
     * Aynı yüklemede aynı anda tek işlem (ör. iki sekme). Kilit alınamazsa tarayıcı
     * güncel durumu alıp tekrar dener.
     */
    private function withLock(VideoUpload $upload, callable $callback)
    {
        /** @var Lock $lock */
        $lock = Cache::lock("video-upload:{$upload->id}", 60);

        if (! $lock->get()) {
            return response()->json($this->state($upload), 409);
        }

        try {
            return $callback($upload->refresh());
        } finally {
            $lock->release();
        }
    }

    private function authorizeUpload(Request $request, VideoUpload $upload): void
    {
        abort_unless($upload->channel_id === $request->user()->channel?->id, 403);
    }
}
