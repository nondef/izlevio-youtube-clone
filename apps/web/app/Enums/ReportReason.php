<?php

namespace App\Enums;

/**
 * Şikayet nedeni. Değerler resources/js/Components/ReportDialog.vue ve
 * yönetim panelindeki aynı adlı enum ile aynı olmalı.
 */
enum ReportReason: string
{
    case Spam = 'spam';
    case Harassment = 'harassment';
    case Hate = 'hate';
    case Violence = 'violence';
    case Sexual = 'sexual';
    case Misinformation = 'misinformation';
    case Copyright = 'copyright';
    case Other = 'other';
}
