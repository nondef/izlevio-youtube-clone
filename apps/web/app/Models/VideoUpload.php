<?php

namespace App\Models;

use App\Contracts\MultipartUploads;
use App\Support\Disks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Süren bir yükleme (bkz. UploadSessionController).
 *
 *  - direct: parçalar doğrudan nesne depolamaya gider; storage_key / storage_upload_id
 *    depolamadaki yüklemeyi gösterir.
 *  - proxy: parçalar local diskte tek bir dosyanın sonuna eklenir; "received" sunucuya
 *    ulaşan bayt sayısıdır.
 */
class VideoUpload extends Model
{
    use HasUlids, Prunable;

    protected $guarded = [];

    protected $casts = [
        'size' => 'integer',
        'received' => 'integer',
        'part_size' => 'integer',
    ];

    public function channel()
    {
        return $this->belongsTo(Channel::class);
    }

    public function isDirect(): bool
    {
        return $this->storage_upload_id !== null;
    }

    public function partsTotal(): int
    {
        return (int) ceil($this->size / $this->part_size);
    }

    /** proxy: local diskteki yarım dosya */
    public function partialPath(): string
    {
        return "chunked-uploads/{$this->id}.part";
    }

    public function isComplete(): bool
    {
        return $this->received >= $this->size;
    }

    /** Yüklemeyi iptal eder: ulaşmış parçalar ve kayıt silinir */
    public function discard(): void
    {
        $this->deleteParts();
        $this->delete();
    }

    /** Bir gündür ilerlemeyen yüklemeler (model:prune) */
    public function prunable(): Builder
    {
        return static::where('updated_at', '<', now()->subDay());
    }

    protected function pruning(): void
    {
        $this->deleteParts();

        if ($this->isDirect() && Video::where('raw_file_path', $this->storage_key)->doesntExist()) {
            Disks::deleteQuietly(Disks::rawVideos(), $this->storage_key);
        }
    }

    private function deleteParts(): void
    {
        // Kayıt kesinleşince (ör. hesap silme transaction'ı geri alınırsa yükleme kaldığı yerden sürebilsin);
        // transaction yoksa hemen
        $direct = $this->isDirect();
        [$key, $uploadId, $partialPath] = [$this->storage_key, $this->storage_upload_id, $this->partialPath()];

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
