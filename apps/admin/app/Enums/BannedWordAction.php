<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Yasaklı kelime metinde geçince sitede ne olur; değerler sitedeki App\Enums\BannedWordAction ile aynı olmalı.
 */
enum BannedWordAction: string implements HasColor, HasLabel
{
    // Metin kaydedilmez, kullanıcı doğrulama hatası görür
    case Block = 'block';
    // Metin kaydedilir, kelime yıldızlanır
    case Mask = 'mask';

    public function getLabel(): string
    {
        return __(match ($this) {
            self::Block => 'Engelle',
            self::Mask => 'Yıldızla',
        });
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Block => 'danger',
            self::Mask => 'warning',
        };
    }
}
