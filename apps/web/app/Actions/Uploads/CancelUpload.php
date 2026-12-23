<?php

namespace App\Actions\Uploads;

use App\Contracts\MultipartUploads;
use App\Models\VideoUpload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Yüklemeyi iptal eder: ulaşmış parçalar ve kayıt silinir */
class CancelUpload
{
    public function __invoke(VideoUpload $upload): void
    {
        self::deleteParts($upload);

        $upload->delete();
    }

    /**
     * Depolamadaki yarım yükleme (direct) ya da sunucudaki yarım dosya (proxy). Kayıt kesinleşince
     * silinir (ör. hesap silme transaction'ı geri alınırsa yükleme kaldığı yerden sürebilsin);
     * transaction yoksa hemen. Yarım yükleme temizliği (VideoUpload::pruning) de bunu kullanır.
     */
    public static function deleteParts(VideoUpload $upload): void
    {
        $direct = $upload->isDirect();
        [$key, $uploadId, $partialPath] = [$upload->storage_key, $upload->storage_upload_id, $upload->partialPath()];

        DB::afterCommit(function () use ($direct, $key, $uploadId, $partialPath) {
            if ($direct) {
                // Depolama o an kapalıysa yükleme kaydı yine silinir; yarım yükleme servis
                // tarafında kalır (S3 servislerinde bunun için ayrıca süre kuralı tanımlanabilir)
                rescue(fn () => app(MultipartUploads::class)->abort($key, $uploadId));

                return;
            }

            Storage::disk('local')->delete($partialPath);
        });
    }
}
