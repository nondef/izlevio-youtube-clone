<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Şikayet nedeni; değerler sitedeki App\Enums\ReportReason ile aynı olmalı.
 */
enum ReportReason: string implements HasLabel
{
    case Spam = 'spam';
    case Harassment = 'harassment';
    case Hate = 'hate';
    case Violence = 'violence';
    case Sexual = 'sexual';
    case Misinformation = 'misinformation';
    case Copyright = 'copyright';
    case Other = 'other';

    public function getLabel(): string
    {
        return __(match ($this) {
            self::Spam => 'Spam veya yanıltıcı',
            self::Harassment => 'Taciz veya zorbalık',
            self::Hate => 'Nefret söylemi',
            self::Violence => 'Şiddet içeren içerik',
            self::Sexual => 'Cinsel içerik',
            self::Misinformation => 'Yanlış bilgi',
            self::Copyright => 'Telif hakkı ihlali',
            self::Other => 'Diğer',
        });
    }
}
