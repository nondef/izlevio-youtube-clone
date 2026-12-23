<?php

namespace App\Http\Controllers\Video;

use App\Http\Controllers\Controller;
use App\Models\Video;
use App\Support\Disks;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Videonun HLS dosyaları (oynatma listeleri ve parçalar). Dosyalar anonim okunamayan depolamada
 * durur; her istekte VideoPolicy::view denetlenir. Böylece gizlenen ya da yönetimce kaldırılan
 * videonun adresi önceden bilinse de oynatılamaz; sahibi kendi gizli videosunu izleyebilir.
 *
 *  - Oynatma listeleri (.m3u8) buradan döner: içlerindeki göreli adresler (kaliteler, parçalar)
 *    bu adrese göre çözülür ve her biri yine buraya gelir.
 *  - Parçalar depolamadaki kısa ömürlü imzalı adrese yönlendirilir; bayt PHP'den geçmez.
 *    Nesne depolama yoksa (yerel disk) dosya buradan akıtılır.
 */
class VideoMediaController extends Controller
{
    private const CONTENT_TYPES = [
        'm3u8' => 'application/vnd.apple.mpegurl',
        'ts' => 'video/mp2t',
        'm4s' => 'video/iso.segment',
        'mp4' => 'video/mp4',
        'aac' => 'audio/aac',
    ];

    public function __invoke(Video $video, string $path): Response
    {
        // Başkasına 403 değil 404: video var mı yok mu anlaşılmasın
        abort_unless(Gate::allows('view', $video), 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        abort_unless(isset(self::CONTENT_TYPES[$extension]) && $this->isSafe($path), 404);

        $key = $video->mediaDirectory().'/'.$path;
        $disk = Disks::videos();

        // Liste her istekte yeniden denetlenir: önbellekten oynatılmasın (gizlenen video da)
        $private = ['Cache-Control' => 'private, no-cache'];

        if ($extension === 'm3u8') {
            $body = rescue(fn () => $disk->get($key), report: false);
            abort_if($body === null, 404);

            return response($body, 200, ['Content-Type' => self::CONTENT_TYPES[$extension]] + $private);
        }

        $url = Disks::temporaryVideoUrl($key, now()->addSeconds(config('video.segment_url_ttl')));

        if ($url !== null) {
            // Yönlendirme önbelleğe alınmasın: imzalı adresin süresi dolar
            return redirect()->away($url)->header('Cache-Control', 'no-store');
        }

        abort_unless($disk->exists($key), 404);

        return $disk->response($key, headers: ['Content-Type' => self::CONTENT_TYPES[$extension]] + $private);
    }

    /** Yol videonun HLS klasöründe kalmalı: üst klasöre çıkış ya da başka ayraç yok */
    private function isSafe(string $path): bool
    {
        return ! str_contains($path, '\\')
            && ! str_contains($path, "\0")
            && ! in_array('..', explode('/', $path), true)
            && ! in_array('', explode('/', $path), true);
    }
}
