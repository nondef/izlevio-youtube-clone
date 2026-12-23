<?php

namespace App\Support;

use App\Models\Channel;
use App\Models\Video;
use Illuminate\Support\Str;

/**
 * Sayfanın ilk HTML'ine sunucuda yazılan başlık ve paylaşım etiketleri (Open Graph,
 * Twitter). WhatsApp, X, Discord gibi uygulamalar bağlantı önizlemesini JavaScript
 * çalıştırmadan bu etiketlerden oluşturur; arama motorları da önce bunları okur.
 *
 * Controller'lar Inertia yanıtına withViewData(['meta' => ...]) ile ekler: yalnızca
 * sunucudaki şablon (app.blade.php) görür, sayfa verisine eklenmez.
 */
final class PageMeta
{
    private const DESCRIPTION_LENGTH = 200;

    private function __construct(
        public readonly string $title,
        public readonly string $description,
        public readonly ?string $image = null,
        public readonly ?string $url = null,
        public readonly string $type = 'website',
        // summary_large_image: büyük görselli kart (video); summary: küçük görsel (kanal)
        public readonly string $twitterCard = 'summary',
        // Arama motorları dizine eklemesin (ör. sahibinin baktığı gizli video)
        public readonly bool $noIndex = false,
    ) {}

    /** Özel bir sayfa bilgisi verilmeyen sayfalar için */
    public static function default(): self
    {
        return new self(
            title: config('app.name'),
            description: __('Videolar izleyin, kanallara abone olun ve kendi videolarınızı paylaşın.'),
        );
    }

    /** Hata sayfaları önizlemelere ve aramaya girmez */
    public static function forError(string $title): self
    {
        return new self(title: $title, description: self::default()->description, noIndex: true);
    }

    public static function forVideo(Video $video): self
    {
        // Yalnızca sahibinin görebildiği video: içeriği önizlemelere ve aramaya sızmasın
        if (! $video->isPublic()) {
            return new self(title: config('app.name'), description: self::default()->description, noIndex: true);
        }

        $video->loadMissing('channel');

        return new self(
            title: $video->title,
            description: self::excerpt($video->description) ?: __(':channel kanalından bir video', ['channel' => $video->channel->name]),
            image: self::absolute($video->video_thumbnail),
            url: route('view', ['v' => $video->id]),
            type: 'video.other',
            twitterCard: 'summary_large_image',
        );
    }

    public static function forChannel(Channel $channel): self
    {
        return new self(
            title: $channel->name,
            description: self::excerpt($channel->description) ?: __(':channel kanalının videoları', ['channel' => $channel->name]),
            image: self::absolute($channel->channel_photo_url),
            url: route('channel.home', ['identifier' => $channel->identifier]),
            type: 'profile',
        );
    }

    /** Inertia yanıtının withViewData() çağrısı için */
    public function toViewData(): array
    {
        return ['meta' => $this];
    }

    private static function excerpt(?string $text): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $text))), self::DESCRIPTION_LENGTH);
    }

    /** Önizleme görselleri tam adres olmalı (yerel diskte /storage/... göreli gelir) */
    private static function absolute(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        return Str::startsWith($url, ['http://', 'https://']) ? $url : url($url);
    }
}
