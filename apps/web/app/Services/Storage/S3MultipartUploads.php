<?php

namespace App\Services\Storage;

use App\Contracts\MultipartUploads;
use Aws\S3\S3Client;
use DateTimeInterface;

/**
 * S3 uyumlu depolamada (SeaweedFS, Cloudflare R2, AWS S3...) parçalı yükleme.
 */
class S3MultipartUploads implements MultipartUploads
{
    /**
     * @param  S3Client  $client     Laravel'in depolamaya bağlandığı istemci
     * @param  S3Client  $presigner  tarayıcıya verilen adresleri imzalayan istemci; depolamanın
     *                               tarayıcıdan görünen adresi farklıysa (ör. Docker içi ad) ayrıdır
     */
    public function __construct(
        private readonly S3Client $client,
        private readonly S3Client $presigner,
        private readonly string $bucket,
    ) {}

    public function create(string $key, string $contentType): string
    {
        return $this->client->createMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'ContentType' => $contentType,
        ])['UploadId'];
    }

    public function partUrl(string $key, string $uploadId, int $partNumber, DateTimeInterface $expiresAt): string
    {
        $command = $this->presigner->getCommand('UploadPart', [
            'Bucket' => $this->bucket,
            'Key' => $key,
            'UploadId' => $uploadId,
            'PartNumber' => $partNumber,
        ]);

        return (string) $this->presigner->createPresignedRequest($command, $expiresAt)->getUri();
    }

    public function parts(string $key, string $uploadId): array
    {
        return collect($this->listParts($key, $uploadId))
            // Bazı servisler (SeaweedFS) boyutu metin olarak döner
            ->mapWithKeys(fn (array $part) => [(int) $part['PartNumber'] => (int) $part['Size']])
            ->sortKeys()
            ->all();
    }

    public function complete(string $key, string $uploadId): void
    {
        $parts = collect($this->listParts($key, $uploadId))
            ->map(fn (array $part) => ['PartNumber' => (int) $part['PartNumber'], 'ETag' => $part['ETag']])
            ->sortBy('PartNumber')
            ->values()
            ->all();

        $this->client->completeMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'UploadId' => $uploadId,
            'MultipartUpload' => ['Parts' => $parts],
        ]);
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->client->abortMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'UploadId' => $uploadId,
        ]);
    }

    public function head(string $key, int $bytes): string
    {
        return (string) $this->client->getObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'Range' => 'bytes=0-'.($bytes - 1),
        ])['Body'];
    }

    /** Tüm parçalar (1000'den fazlaysa sayfa sayfa) */
    private function listParts(string $key, string $uploadId): array
    {
        $parts = [];
        $marker = null;

        do {
            $page = $this->client->listParts(array_filter([
                'Bucket' => $this->bucket,
                'Key' => $key,
                'UploadId' => $uploadId,
                'PartNumberMarker' => $marker,
            ]));

            array_push($parts, ...($page['Parts'] ?? []));
            $marker = $page['IsTruncated'] ? $page['NextPartNumberMarker'] : null;
        } while ($marker);

        return $parts;
    }
}
