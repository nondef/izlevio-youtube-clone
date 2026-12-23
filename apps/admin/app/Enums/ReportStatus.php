<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Şikayetin durumu; değerler sitedeki App\Enums\ReportStatus ile aynı olmalı.
 */
enum ReportStatus: string implements HasColor, HasLabel
{
    // Yönetici henüz bakmadı
    case Pending = 'pending';
    // İçerik kaldırıldı ya da silindi
    case Resolved = 'resolved';
    // İçerik uygun bulundu
    case Dismissed = 'dismissed';

    public function getLabel(): string
    {
        return __(match ($this) {
            self::Pending => 'Bekliyor',
            self::Resolved => 'İşlem yapıldı',
            self::Dismissed => 'Reddedildi',
        });
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Resolved => 'success',
            self::Dismissed => 'gray',
        };
    }
}
