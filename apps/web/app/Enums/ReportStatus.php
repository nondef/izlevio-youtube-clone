<?php

namespace App\Enums;

enum ReportStatus: string
{
    // Yönetici henüz bakmadı
    case Pending = 'pending';
    // İçerik kaldırıldı ya da silindi
    case Resolved = 'resolved';
    // İçerik uygun bulundu
    case Dismissed = 'dismissed';
}
