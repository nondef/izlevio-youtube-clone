<?php

namespace App\Support;

/**
 * Hata sayfalarının metinleri: Inertia sayfası (resources/js/Pages/Error.vue) ve
 * Vite olmadan da çalışan Blade yedekleri (resources/views/errors) aynı metni kullanır.
 */
final class ErrorPage
{
    private const PAGES = [
        403 => ['Erişim engellendi', 'Bu sayfayı görüntüleme izniniz yok. Doğru hesapla giriş yaptığınızdan emin olun.'],
        404 => ['Sayfa bulunamadı', 'Aradığınız video ya da sayfa kaldırılmış, gizlenmiş veya hiç var olmamış olabilir.'],
        405 => ['Bu işlem yapılamıyor', 'Bu adres bu şekilde kullanılamıyor. Bağlantıyı kontrol edip tekrar deneyin.'],
        419 => ['Oturumun süresi doldu', 'Sayfa uzun süre açık kaldığı için güvenlik anahtarı yenilenmeli. Sayfayı yenileyip tekrar deneyin.'],
        429 => ['Biraz yavaşlayın', 'Kısa sürede çok fazla istek gönderildi. Birkaç saniye bekleyip tekrar deneyin.'],
        500 => ['Bir şeyler ters gitti', 'Sunucuda beklenmeyen bir hata oluştu. Birazdan tekrar deneyin.'],
        503 => ['Kısa bir moladayız', 'Site şu an bakımda. Birazdan geri döneceğiz.'],
    ];

    /**
     * @return array{status: int, title: string, description: string, retryAfter: ?int, appName: string}
     */
    public static function for(int $status, ?int $retryAfter = null): array
    {
        [$title, $description] = self::PAGES[$status]
            ?? ($status >= 500
                ? self::PAGES[500]
                : ['Bir sorun oluştu', 'İstek tamamlanamadı. Bağlantıyı kontrol edip tekrar deneyin.']);

        return [
            'status' => $status,
            'title' => __($title),
            'description' => __($description),
            // 429 / 503: kaç saniye sonra tekrar denenebileceği (Retry-After)
            'retryAfter' => $retryAfter,
            // Hata, paylaşılan verileri ekleyen ara katmandan önce de oluşabilir
            'appName' => config('app.name'),
        ];
    }
}
