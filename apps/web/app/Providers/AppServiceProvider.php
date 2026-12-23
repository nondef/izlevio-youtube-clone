<?php

namespace App\Providers;

use App\Contracts\MultipartUploads;
use App\Contracts\TranscoderEvents;
use App\Contracts\VideoTranscoder;
use App\Services\Storage\S3MultipartUploads;
use App\Services\Transcoding\RedisStreamTranscoder;
use App\Services\Transcoding\RedisTranscoderEvents;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Bildirimler kişi, video ve yorum sütunlarıyla yazılır (bkz. DatabaseNotificationChannel)
        $this->app->bind(\Illuminate\Notifications\Channels\DatabaseChannel::class, \App\Notifications\Channels\DatabaseNotificationChannel::class);

        $this->app->bind(VideoTranscoder::class, fn () => new RedisStreamTranscoder(
            redis: Redis::connection(config('services.transcoder.redis_connection')),
            stream: (string) config('services.transcoder.stream'),
            statusUrl: (string) config('services.transcoder.url'),
            token: (string) config('services.transcoder.token'),
        ));

        $this->app->bind(TranscoderEvents::class, fn () => new RedisTranscoderEvents(
            redis: Redis::connection(config('services.transcoder.redis_connection')),
            stream: (string) config('services.transcoder.events_stream'),
            group: (string) config('services.transcoder.events_group'),
        ));

        $this->app->bind(MultipartUploads::class, function () {
            $config = config('filesystems.disks.'.config('filesystems.raw_video_disk'));
            $client = Storage::disk(config('filesystems.raw_video_disk'))->getClient();

            return new S3MultipartUploads(
                client: $client,
                // Tarayıcı depolamaya farklı bir adresten ulaşıyorsa adresler onunla imzalanır
                presigner: ($config['public_endpoint'] ?? null)
                    ? Storage::build(['endpoint' => $config['public_endpoint']] + $config)->getClient()
                    : $client,
                bucket: $config['bucket'],
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $key = fn (Request $request) => (string) ($request->user()?->id ?: $request->ip());

        RateLimiter::for('global', function (Request $request) use ($key) {
            if ($request->routeIs('channel-dashboard.video.upload.chunk', 'channel-dashboard.video.upload.part')) {
                return Limit::none();
            }

            // Oynatıcı ve çevrimdışı indirme her video parçasını ayrı ister (bkz. VideoMediaController);
            // sayfa isteklerinin sınırı bunlara yetmez. Ayrı ve geniş bir sınır: indirme 4 paralel istekle
            // dakikada yüzlerce parça alabilir.
            if ($request->routeIs('video.media')) {
                return Limit::perMinute(3000)->by('media:'.$key($request));
            }

            return Limit::perMinute($request->user() ? 300 : 120)->by($key($request));
        });

        RateLimiter::for('auth', function (Request $request) {
            if ($request->isMethodSafe()) {
                return Limit::none();
            }

            $ip = $request->ip();
            $actor = (string) ($request->user()?->id ?: $ip);

            return match (true) {
                $request->routeIs('register.store') => [
                    Limit::perHour(5)->by('register-h:'.$ip),
                    Limit::perDay(20)->by('register-d:'.$ip),
                ],
                $request->routeIs('password.email') => [
                    Limit::perHour(5)->by('forgot-ip:'.$ip),
                    Limit::perHour(3)->by('forgot-mail:'.Str::lower((string) $request->input('email'))),
                ],
                // Parola doğrulayan uçlar: kaba kuvvete karşı
                $request->routeIs('password.update', 'password.confirm.store', 'user-password.update') =>
                Limit::perMinute(5)->by('password:'.$actor),
                // Fortify'ın "login" sınırı e-posta+IP başına; e-posta değiştirerek denemeye karşı IP başına da
                $request->routeIs('login.store', 'two-factor.login', 'passkey.login') =>
                Limit::perMinute(20)->by('login-ip:'.$ip),
                default => Limit::perMinute(20)->by('auth:'.$actor),
            };
        });

        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)->by($key($request)));

        RateLimiter::for('comments', fn (Request $r) => [
            Limit::perMinute(10)->by('m:'.$key($r)),
            Limit::perDay(300)->by('d:'.$key($r)),
        ]);

        // Oy, kalp/sabitleme, listeye ekleme/çıkarma gibi tek tıklık işlemler
        RateLimiter::for('interactions', fn (Request $r) => Limit::perMinute(60)->by($key($r)));

        RateLimiter::for('subscriptions', fn (Request $r) => [
            Limit::perMinute(30)->by('m:'.$key($r)),
            Limit::perDay(300)->by('d:'.$key($r)),
        ]);

        RateLimiter::for('reports', fn (Request $r) => [
            Limit::perMinute(10)->by('m:'.$key($r)),
            Limit::perDay(50)->by('d:'.$key($r)),
        ]);

        // Yeni yükleme oturumu başlatma
        RateLimiter::for('uploads', fn (Request $r) => [
            Limit::perHour(config('video.hourly_upload_sessions'))->by('h:'.$key($r)),
            Limit::perDay(config('video.daily_upload_sessions'))->by('d:'.$key($r)),
        ]);

        // Parçalar: proxy modunda 5 MB'lık parçalar, hızlı bağlantıda dakikada yüzlerce istek
        RateLimiter::for('upload-chunks', fn (Request $r) => Limit::perMinute(1200)->by($key($r)));

        RateLimiter::for('transcode-retry', fn (Request $r) => Limit::perHour(10)->by($key($r)));

        RateLimiter::for('watch', fn (Request $r) => Limit::perMinute(30)->by($key($r)));
        RateLimiter::for('watch-progress', fn (Request $r) => Limit::perMinute(60)->by($key($r)));

        RateLimiter::for('account-delete', fn (Request $r) => Limit::perMinute(6)->by($key($r)));

        // Sanctum API (ileride apps/mobile da kullanacak)
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(60)->by($key($r)));

        // Yük testinde sanal kullanıcıların hepsi aynı IP'den gelir; sınırlar ölçümü bozmasın.
        // Yalnızca yerelde ve LOAD_TEST=true iken; yayında hiçbir etkisi yok.
        if (config('app.load_test') && $this->app->environment('local')) {
            foreach ([
                'global', 'auth', 'search', 'comments', 'interactions', 'subscriptions', 'reports', 'uploads',
                'upload-chunks', 'transcode-retry', 'watch', 'watch-progress', 'account-delete', 'api',
            ] as $name) {
                RateLimiter::for($name, fn () => Limit::none());
            }
        }
    }
}
