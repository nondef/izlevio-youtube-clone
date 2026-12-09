<?php

namespace App\Enums;

/**
 * Yasaklı kelime metinde geçince ne olur (bkz. App\Support\WordFilter).
 */
enum BannedWordAction: string
{
    // Metin kaydedilmez, kullanıcı doğrulama hatası görür
    case Block = 'block';
    // Metin kaydedilir, kelime yıldızlanır
    case Mask = 'mask';
}
