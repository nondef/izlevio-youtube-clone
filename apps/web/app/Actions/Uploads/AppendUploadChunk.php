<?php

namespace App\Actions\Uploads;

use App\Exceptions\UploadRejected;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Support\Uploads\Mp4Check;
use Illuminate\Support\Facades\Storage;

/**
 * proxy: bir parçayı yarım dosyanın sonuna ekler. "offset" parçanın dosyadaki yeridir ve
 * sunucunun aldığı bayt sayısıyla aynı olmalıdır; değilse 409 ile doğru konum döner.
 * Son parçayla dosya tamamlanınca videoyu oluşturup döner; aksi halde null.
 *
 * Son adım tekrar çalıştırılabilir: dosyanın tamamı ulaştıktan sonra video oluşturulamazsa
 * (ör. veritabanı kesintisi) tarayıcı dosyanın sonundan boş bir parça göndererek yeniden dener.
 */
class AppendUploadChunk
{
    public function __construct(private readonly CreateVideoFromUpload $createVideo) {}

    /** @throws UploadRejected */
    public function __invoke(VideoUpload $upload, int $offset, string $body): ?Video
    {
        if ($offset !== $upload->received) {
            throw UploadRejected::withStatus(409, ['offset' => $upload->received]);
        }

        $length = strlen($body);

        // Dosyanın tamamı zaten sunucuda: yalnızca son adım (video oluşturma) yeniden denenir
        if ($length === 0 && $upload->isComplete()) {
            return $this->finish($upload);
        }

        if ($length === 0 || $upload->received + $length > $upload->size) {
            throw UploadRejected::withStatus(422, ['message' => __('Parça dosya boyutuyla uyuşmuyor.'), 'offset' => $upload->received]);
        }

        if (! $this->append(Storage::disk('local')->path($upload->partialPath()), $body, $upload->received)) {
            throw UploadRejected::withStatus(507, [
                'message' => __('Parça sunucuya kaydedilemedi. Biraz sonra tekrar deneyin.'),
                'offset' => $upload->received,
            ]);
        }

        $upload->update(['received' => $upload->received + $length]);

        return $upload->isComplete() ? $this->finish($upload) : null;
    }

    /** Tamamlanan dosyayı denetler, ham video olarak taşır ve videoyu oluşturur */
    private function finish(VideoUpload $upload): Video
    {
        $disk = Storage::disk('local');
        $rawPath = $upload->proxyRawPath();

        // Önceki denemede taşınmışsa yarım dosya artık yoktur
        if ($disk->exists($upload->partialPath())) {
            if (! Mp4Check::file($disk->path($upload->partialPath()))) {
                app(CancelUpload::class)($upload);

                throw UploadRejected::notMp4();
            }

            $disk->move($upload->partialPath(), $rawPath);
        }

        if (! $disk->exists($rawPath)) {
            app(CancelUpload::class)($upload);

            throw UploadRejected::withStatus(404, ['message' => __('Yüklenen dosya sunucuda bulunamadı. Videoyu yeniden yükleyin.')]);
        }

        return ($this->createVideo)($upload, $rawPath);
    }

    /**
     * Parçayı yarım dosyanın sonuna ekler. Disk dolu ya da yazılamıyorsa yarım yazılan kısım
     * geri alınır ve false döner: "received" ile diskteki dosya hep aynı kalır, tarayıcı aynı parçayı
     * aynı konumdan yeniden gönderir.
     */
    protected function append(string $path, string $body, int $offset): bool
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
}
