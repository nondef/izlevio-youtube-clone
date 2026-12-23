<?php

namespace App\Actions\Uploads;

use App\Contracts\MultipartUploads;
use App\Models\Channel;
use App\Models\VideoUpload;
use App\Support\Disks;
use App\Support\UploadSizes;
use App\Support\Uploads\UploadQuota;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Yükleme oturumu açar. Depolama servisi varsa (direct) parçalar oraya gidecektir; yoksa
 * (proxy) local diskte boş bir yarım dosya oluşturulur.
 */
class OpenUpload
{
    public function __construct(
        private readonly MultipartUploads $multipart,
        private readonly UploadQuota $quota,
    ) {}

    public function __invoke(Channel $channel, string $fileName, int $size): VideoUpload
    {
        $this->quota->check($channel, $size);

        $upload = new VideoUpload([
            'channel_id' => $channel->id,
            'file_name' => $fileName,
            'size' => $size,
        ]);

        if (Disks::rawVideosAreLocal()) {
            $upload->save();
            Storage::disk('local')->put($upload->partialPath(), '');

            return $upload;
        }

        $key = 'raw-video-files/'.Str::random(40).'.mp4';

        try {
            $uploadId = $this->multipart->create($key, 'video/mp4');
        } catch (Throwable $e) {
            report($e);
            abort(503, __('Depolama servisine ulaşılamadı. Biraz sonra tekrar deneyin.'));
        }

        $upload->fill([
            'storage_key' => $key,
            'storage_upload_id' => $uploadId,
            'part_size' => UploadSizes::partSizeBytes($upload->size),
        ])->save();

        return $upload;
    }
}
