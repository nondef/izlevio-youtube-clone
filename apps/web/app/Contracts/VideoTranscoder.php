<?php

namespace App\Contracts;

use App\Models\Video;

/**
 * Videoları oynatılabilir hale getiren servis. Uygulamanın geri kalanı yalnızca bu
 * arayüzü bilir; kendi Node.js servisimiz yerine ileride Mux / Bunny gibi bir sağlayıcı
 * kullanmak için yeni bir uygulama yazmak yeterlidir.
 */
interface VideoTranscoder
{
    /**
     * Videoyu dönüştürme kuyruğuna gönderir.
     *
     * İş kimliğini çağıran taraf üretir ve gönderimden ÖNCE videoya kaydeder; böylece
     * servis işi hemen alıp bildirim gönderse bile Laravel o işi tanır.
     *
     * @throws \App\Exceptions\TranscoderUnavailableException
     */
    public function submit(Video $video, string $jobId): void;

    /**
     * Servisteki işin son durumunu olaylarla aynı biçimde döner (olay kaçırıldıysa senkronizasyon için).
     * Servis işi tanımıyor ve iş kuyrukta da yoksa durum "lost" olur: kuyruğa hiç ulaşmamış ya da
     * kuyruktan düşmüştür, yeniden gönderilmesi gerekir.
     *
     * @return array{status: string, progress: int, error: ?string, result: ?array}
     */
    public function status(string $jobId): array;

    /**
     * İşi serviste iptal eder: henüz alınmamışsa atlanır, çalışıyorsa FFmpeg durdurulur ve
     * çıktı yazılmaz. Zaten bitmiş ya da servisin tanımadığı iş için sessizce geçer.
     *
     * @throws \App\Exceptions\TranscoderUnavailableException
     */
    public function cancel(string $jobId): void;
}
