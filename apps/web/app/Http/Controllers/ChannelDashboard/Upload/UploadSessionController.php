<?php

namespace App\Http\Controllers\ChannelDashboard\Upload;

use App\Actions\Uploads\AppendUploadChunk;
use App\Actions\Uploads\CancelUpload;
use App\Actions\Uploads\CompleteDirectUpload;
use App\Actions\Uploads\OpenUpload;
use App\Contracts\MultipartUploads;
use App\Exceptions\UploadRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChannelDashboard\Upload\UploadRequest;
use App\Http\Resources\UploadSessionResource;
use App\Models\Channel;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Support\Uploads\UploadLock;
use Illuminate\Http\Request;

/**
 * Bir videonun yüklenmesi. Tarayıcı önce bir yükleme oturumu açar, sonra dosyayı
 * parçalar halinde gönderir; sayfa yenilense de bağlantı kopsa da sunucuya ne kadarının
 * ulaştığını sorup kaldığı yerden devam eder. İki yol vardır:
 *
 *  - direct (varsayılan): parçalar imzalı adreslerle doğrudan nesne depolamaya (SeaweedFS)
 *    gider; dosya PHP'den geçmez. Laravel yalnızca yüklemeyi açar, adres imzalar ve
 *    sonunda parçaları birleştirir. Böylece Laravel birden fazla sunucuda çalışabilir.
 *  - proxy: depolama servisi olmadan (RAW_VIDEO_DISK=local) parçalar Laravel'e gelir ve
 *    sunucunun diskinde birleştirilir. Yalnızca tek web sunucusunda çalışır (bkz. config/video.php).
 *
 * Asıl iş App\Actions\Uploads altındadır; yetki rotada (can:manage,upload → VideoUploadPolicy),
 * yanıt biçimi UploadSessionResource'tadır. Burada kilit ve yanıtlar kalır.
 */
class UploadSessionController extends Controller
{
    /** İmzalı parça adresinin geçerlilik süresi */
    private const PART_URL_TTL_MINUTES = 60;

    public function __construct(private readonly MultipartUploads $multipart) {}

    /** Yükleme oturumu açar */
    public function store(UploadRequest $request, Channel $channel, OpenUpload $open)
    {
        return $this->rejectionsAsResponse(function () use ($request, $channel, $open) {
            $upload = $open($channel, $request->validated('file_name'), $request->validated('size'));

            return (new UploadSessionResource($upload))->response()->setStatusCode(201);
        });
    }

    /** Kaldığı yerden devam etmek için: depolamaya / sunucuya ulaşan kısım */
    public function session(VideoUpload $upload)
    {
        return new UploadSessionResource($upload);
    }

    /** direct: bir parçanın doğrudan depolamaya gönderileceği imzalı adres */
    public function part(Request $request, VideoUpload $upload)
    {
        abort_unless($upload->isDirect(), 409, __('Bu yükleme parçalarını sunucuya gönderiyor.'));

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
    public function complete(VideoUpload $upload, CompleteDirectUpload $complete)
    {
        abort_unless($upload->isDirect(), 409, __('Bu yükleme parçalarını sunucuya gönderiyor.'));

        return $this->withLock($upload, fn (VideoUpload $upload) => $this->created($complete($upload)));
    }

    /**
     * proxy: bir parçayı alır. "Upload-Offset" başlığı parçanın dosyadaki yeridir ve
     * sunucunun aldığı bayt sayısıyla aynı olmalıdır; değilse 409 ile doğru konum döner.
     */
    public function chunk(Request $request, VideoUpload $upload, AppendUploadChunk $append)
    {
        abort_if($upload->isDirect(), 409, __('Bu yükleme parçalarını doğrudan depolamaya gönderiyor.'));

        $offset = $request->header('Upload-Offset');
        abort_unless(is_numeric($offset), 400, __('Upload-Offset başlığı eksik.'));

        return $this->withLock($upload, function (VideoUpload $upload) use ($request, $offset, $append) {
            $video = $append($upload, (int) $offset, $request->getContent());

            return $video ? $this->created($video) : ['offset' => $upload->received];
        });
    }

    /** Yüklemeyi iptal eder; ulaşmış parçalar silinir */
    public function cancel(VideoUpload $upload, CancelUpload $cancel)
    {
        $cancel($upload);

        return response()->noContent();
    }

    private function created(Video $video)
    {
        return response()->json([
            'video' => $video->only('id', 'title', 'description', 'is_published'),
        ], 201);
    }

    /** Kilit alınamazsa güncel durum 409 ile döner; tarayıcı alıp tekrar dener */
    private function withLock(VideoUpload $upload, callable $callback)
    {
        return UploadLock::run(
            $upload,
            fn (VideoUpload $upload) => $this->rejectionsAsResponse(fn () => $callback($upload)),
            fn (VideoUpload $upload) => (new UploadSessionResource($upload))->response()->setStatusCode(409),
        );
    }

    /**
     * Ret yanıtları olduğu gibi döner. Exception handler'a bırakılsaydı JSON beklemeyen
     * isteklerde genel hata sayfasına dönüşürdü.
     */
    private function rejectionsAsResponse(callable $callback)
    {
        try {
            return $callback();
        } catch (UploadRejected $rejected) {
            return $rejected->toResponse();
        }
    }
}
