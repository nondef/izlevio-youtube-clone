<?php

namespace App\Enums;

/**
 * Videonun kategorisi; ana sayfadaki kategori çipleri bunlardan oluşur.
 */
enum VideoCategory: string
{
    case Music = 'music';
    case Gaming = 'gaming';
    case Education = 'education';
    case Science = 'science';
    case Sports = 'sports';
    case News = 'news';
    case Entertainment = 'entertainment';
    case Comedy = 'comedy';
    case Film = 'film';
    case Travel = 'travel';
    case HowTo = 'howto';
    case Vlog = 'vlog';

    public function label(): string
    {
        return __(match ($this) {
            self::Music => 'Müzik',
            self::Gaming => 'Oyun',
            self::Education => 'Eğitim',
            self::Science => 'Bilim ve teknoloji',
            self::Sports => 'Spor',
            self::News => 'Haberler',
            self::Entertainment => 'Eğlence',
            self::Comedy => 'Komedi',
            self::Film => 'Film ve animasyon',
            self::Travel => 'Gezi',
            self::HowTo => 'Nasıl yapılır',
            self::Vlog => 'Vlog',
        });
    }

    /**
     * Seçim kutusu ve çipler için [{value, label}]; verilmezse tüm kategoriler.
     *
     * @param  array<int, self>|null  $values
     */
    public static function options(?array $values = null): array
    {
        return collect($values ?? self::cases())
            ->map(fn (self $value) => ['value' => $value->value, 'label' => $value->label()])
            ->values()
            ->all();
    }
}
