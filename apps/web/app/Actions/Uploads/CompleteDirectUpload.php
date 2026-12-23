<?php

namespace App\Actions\Uploads;

use App\Contracts\MultipartUploads;
use App\Exceptions\UploadRejected;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Support\Disks;
use App\Support\Uploads\Mp4Check;

/** direct: tüm parçalar depolamada; birleştir, doğrula ve videoyu oluştur */
class CompleteDirectUpload
{
    public function __construct(
        private readonly MultipartUploads $multipart,
        private readonly CreateVideoFromUpload $createVideo,
    ) {}

    /** @throws UploadRejected */
    public function __invoke(VideoUpload $upload): Video
    {
        if (! $upload->isMerged()) {
            $parts = $this->multipart->parts($upload->storage_key, $upload->storage_upload_id);

            // İmzalı adres parçanın boyutunu sınırlamaz (S3 imzası Content-Length'i kapsamaz).
            // Beklenenden büyük parça tarayıcımızdan gelmez; yükleme silinir ki depolamada yer tutmasın.
            if ($this->hasOversizedParts($upload, $parts)) {
                app(CancelUpload::class)($upload);

                throw UploadRejected::sizeMismatch();
            }

            // Eksik parça varsa tarayıcı onları gönderip tekrar dener
            if (count($parts) !== $upload->partsTotal() || array_sum($parts) !== $upload->size) {
                throw UploadRejected::withStatus(409, [
                    'message' => __('Bazı parçalar henüz depolamaya ulaşmadı.'),
                    'uploaded_parts' => (object) $parts,
                ]);
            }

            $this->multipart->complete($upload->storage_key, $upload->storage_upload_id);
        }

        // Birleştirme parçaları yeniden listeler: denetimden sonra değiştirilen bir parça da
        // dosyaya girebilir. Önceki denemede birleştirilmiş dosya için de son söz dosyanın boyutudur.
        if (Disks::rawVideos()->size($upload->storage_key) !== $upload->size) {
            Disks::deleteQuietly(Disks::rawVideos(), $upload->storage_key);
            $upload->delete();

            throw UploadRejected::sizeMismatch();
        }

        $isMp4 = Mp4Check::bytes($this->multipart->head($upload->storage_key, 4096));

        if (! $isMp4) {
            Disks::deleteQuietly(Disks::rawVideos(), $upload->storage_key);
            $upload->delete();

            throw UploadRejected::notMp4();
        }

        return ($this->createVideo)($upload, $upload->storage_key);
    }

    /**
     * Parça yüklemenin parça boyutundan büyük mü, ya da son parça dosyanın kalanından büyük mü?
     *
     * @param  array<int, int>  $parts  parça numarası => bayt
     */
    private function hasOversizedParts(VideoUpload $upload, array $parts): bool
    {
        $total = $upload->partsTotal();

        foreach ($parts as $number => $bytes) {
            if ($number < 1 || $number > $total || $bytes > $upload->expectedPartSize($number)) {
                return true;
            }
        }

        return false;
    }
}
