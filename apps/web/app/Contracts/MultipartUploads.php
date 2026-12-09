<?php

namespace App\Contracts;

use DateTimeInterface;

/**
 * Ham videoların durduğu nesne depolamada (S3 uyumlu: SeaweedFS, R2...) parçalı yükleme.
 * Tarayıcı her parçayı imzalı bir adrese doğrudan gönderir; Laravel yalnızca yüklemeyi
 * açar, adresleri imzalar ve sonunda parçaları birleştirir.
 */
interface MultipartUploads
{
    /** Yüklemeyi açar ve depolamanın verdiği yükleme kimliğini döner */
    public function create(string $key, string $contentType): string;

    /** Tarayıcının bir parçayı doğrudan göndereceği imzalı adres */
    public function partUrl(string $key, string $uploadId, int $partNumber, DateTimeInterface $expiresAt): string;

    /**
     * Depolamaya ulaşmış parçalar.
     *
     * @return array<int, int> parça numarası => bayt
     */
    public function parts(string $key, string $uploadId): array;

    /** Ulaşmış parçaları tek dosyada birleştirir */
    public function complete(string $key, string $uploadId): void;

    /** Yüklemeyi iptal eder, ulaşmış parçaları siler */
    public function abort(string $key, string $uploadId): void;

    /** Dosyanın ilk baytları (içerik türü kontrolü için) */
    public function head(string $key, int $bytes): string;
}
