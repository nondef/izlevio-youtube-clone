<?php

namespace App\Enums;

/**
 * Bir dönüştürme denemesinin (video_transcodes) durumu.
 */
enum TranscodeStatus: string
{
    // Yüklendi, servise henüz gönderilmedi
    case Pending = 'pending';
    // Serviste sırada bekliyor
    case Queued = 'queued';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
    // Yeniden deneme açıldığı için bırakıldı; servisten gelen geç bildirimleri yok sayılır
    case Canceled = 'canceled';

    public function isFinal(): bool
    {
        return in_array($this, [self::Ready, self::Failed, self::Canceled], true);
    }

    /** Henüz sonuçlanmamış durumlar */
    public static function open(): array
    {
        return [self::Pending, self::Queued, self::Processing];
    }
}
