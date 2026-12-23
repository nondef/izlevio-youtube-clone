<?php

namespace App\Models;

use App\Actions\Uploads\CancelUpload;
use App\Support\Disks;
use App\Support\Uploads\StoragePressure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;

/**
 * Süren bir yükleme (bkz. UploadSessionController, App\Actions\Uploads).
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

    /** direct: parçanın beklenen boyutu; son parça dosyanın kalanı kadardır */
    public function expectedPartSize(int $part): int
    {
        return $part === $this->partsTotal()
            ? $this->size - ($part - 1) * $this->part_size
            : $this->part_size;
    }

    /**
     * direct: parçalar önceki bir denemede birleştirilmiş mi? Birleştirme geri alınamadığı için
     * sonrasında video kaydedilemezse (ör. veritabanı kesintisi) yükleme bu durumda kalır.
     */
    public function isMerged(): bool
    {
        return Disks::rawVideos()->exists($this->storage_key);
    }

    /** proxy: local diskteki yarım dosya */
    public function partialPath(): string
    {
        return "chunked-uploads/{$this->id}.part";
    }

    /**
     * proxy: tamamlanan dosyanın ham video olarak taşındığı yer. Yükleme kimliğinden türetilir ki
     * video oluşturulamazsa son adım tekrar çalıştırılabilsin ve temizlik dosyayı bulabilsin.
     */
    public function proxyRawPath(): string
    {
        return "raw-video-files/{$this->id}.mp4";
    }

    public function isComplete(): bool
    {
        return $this->received >= $this->size;
    }

    /** Bir gündür ilerlemeyen yüklemeler (model:prune) */
    public function prunable(): Builder
    {
        // Depolama dolmaya başlayınca bırakılmış yüklemeler daha erken silinir; UploadQuota açık
        // oturumları aynı ölçütle sayar
        return static::where('updated_at', '<', now()->subHours(StoragePressure::staleUploadHours()));
    }

    /** Yarım parçalar ve videoya dönüşmemiş ham dosya silinir */
    protected function pruning(): void
    {
        CancelUpload::deleteParts($this);

        $rawPath = $this->isDirect() ? $this->storage_key : $this->proxyRawPath();

        if (Video::where('raw_file_path', $rawPath)->doesntExist()) {
            Disks::deleteQuietly($this->isDirect() ? Disks::rawVideos() : Storage::disk('local'), $rawPath);
        }
    }
}
