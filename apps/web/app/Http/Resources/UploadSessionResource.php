<?php

namespace App\Http\Resources;

use App\Contracts\MultipartUploads;
use App\Models\VideoUpload;
use App\Support\UploadSizes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tarayıcının kaldığı yeri bilmesi için yüklemenin durumu (oturum açılınca, sürdürülürken
 * ve kilit meşgulken 409 ile).
 *
 * @mixin VideoUpload
 */
class UploadSessionResource extends JsonResource
{
    /** Yanıt gövdesi "data" altına sarılmaz */
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        if (! $this->isDirect()) {
            return [
                'id' => $this->id,
                'mode' => 'proxy',
                'offset' => $this->received,
                'size' => $this->size,
                'chunk_size' => UploadSizes::chunkSizeBytes(),
            ];
        }

        return [
            'id' => $this->id,
            'mode' => 'direct',
            'size' => $this->size,
            'part_size' => $this->part_size,
            'parts_total' => $this->partsTotal(),
            'uploaded_parts' => (object) $this->uploadedParts(),
        ];
    }

    /** direct: depolamaya ulaşmış parçalar (parça numarası => bayt) */
    private function uploadedParts(): array
    {
        // Yeni yüklemede depolamaya sorulmaz; henüz parça yok
        if ($this->wasRecentlyCreated) {
            return [];
        }

        // Birleştirilmiş yükleme depolamada artık yoktur; parçaların hepsi ulaşmış sayılır ki
        // tarayıcı yeniden göndermeden doğrudan bitirsin
        if ($this->isMerged()) {
            return collect(range(1, $this->partsTotal()))
                ->mapWithKeys(fn (int $part) => [$part => $this->expectedPartSize($part)])
                ->all();
        }

        return app(MultipartUploads::class)->parts($this->storage_key, $this->storage_upload_id);
    }
}
