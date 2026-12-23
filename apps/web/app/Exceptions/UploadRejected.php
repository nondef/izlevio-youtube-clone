<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Yükleme sürecinde (bkz. App\Actions\Uploads) tarayıcıya dönülecek ret. UploadSessionController
 * yakalayıp toResponse() ile olduğu gibi döner; genel hata sayfasına dönüşmez.
 */
class UploadRejected extends RuntimeException
{
    public function __construct(private readonly array $payload, private readonly int $status)
    {
        parent::__construct($payload['message'] ?? '');
    }

    /** 422: dosya alanında doğrulama hatası */
    public static function invalidFile(string $message): self
    {
        return new self(['message' => $message, 'errors' => ['file' => [$message]]], 422);
    }

    public static function sizeMismatch(): self
    {
        return self::invalidFile(__('Yüklenen dosya bildirilen boyutla uyuşmuyor. Lütfen videoyu yeniden yükleyin.'));
    }

    public static function notMp4(): self
    {
        return self::invalidFile(__('Yalnızca MP4 videolar yüklenebilir.'));
    }

    /** Tarayıcının durumu güncelleyip yeniden denemesi gereken (ör. eksik parça, yanlış konum) ya da başka durum kodlu ret */
    public static function withStatus(int $status, array $payload): self
    {
        return new self($payload, $status);
    }

    public function toResponse(): JsonResponse
    {
        return response()->json($this->payload, $this->status);
    }
}
