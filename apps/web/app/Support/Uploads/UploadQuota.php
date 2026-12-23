<?php

namespace App\Support\Uploads;

use App\Exceptions\UploadRejected;
use App\Models\Channel;
use App\Models\VideoUpload;

/**
 * Yeni yükleme oturumu açılmadan önceki denetimler (bkz. config/video.php): depolama doluluğu,
 * eşzamanlı açık yükleme, kanalın günlük sınırları ve toplam kotası.
 *
 * Yüklenecek videonun süresi henüz bilinmez (dönüştürme servisi okur); süre sınırları kanalın
 * var olan videolarına bakar. Günlük sınırlar son 24 saatte oluşturulan videoları sayar: silinen
 * video sayılmaz, vazgeçilen yükleme hiç sayılmaz.
 */
class UploadQuota
{
    public function check(Channel $channel, int $size): void
    {
        if (StoragePressure::isClosed() || ! StoragePressure::hasRoomFor($size)) {
            throw UploadRejected::withStatus(503, [
                'message' => __('Şu an yeni video yüklenemiyor; depolama alanı dolmak üzere. Lütfen daha sonra tekrar deneyin.'),
            ]);
        }

        $open = VideoUpload::where('channel_id', $channel->id)
            ->where('updated_at', '>=', now()->subHours(StoragePressure::staleUploadHours()))
            ->count();

        if ($open >= config('video.max_open_uploads')) {
            throw UploadRejected::invalidFile(trans_choice('Aynı anda en fazla :count video yükleyebilirsiniz. Süren yüklemeler bitince tekrar deneyin.', (int) config('video.max_open_uploads')));
        }

        $quota = config('video.channel_quota_minutes') * 60;

        if ($channel->videos()->sum('duration') >= $quota) {
            throw UploadRejected::invalidFile(__('Kanalınızın video kotası (toplam :hours saat) doldu. Yeni video yüklemek için eski videolarınızdan bazılarını silin.', ['hours' => round($quota / 3600, 1)]));
        }

        // Depolama %85 dolunca günlük sınırlar yarıya iner
        $divisor = StoragePressure::isRestricted() ? 2 : 1;
        $dailyVideos = max(1, intdiv(config('video.daily_videos'), $divisor));
        $dailySeconds = max(60, intdiv(config('video.daily_minutes') * 60, $divisor));

        $today = $channel->videos()->where('created_at', '>=', now()->subDay());

        if ((clone $today)->count() + $open >= $dailyVideos) {
            throw UploadRejected::invalidFile(trans_choice('Bir günde en fazla :count video yükleyebilirsiniz. Yarın tekrar deneyin.', $dailyVideos));
        }

        if ((clone $today)->sum('duration') >= $dailySeconds) {
            throw UploadRejected::invalidFile(__('Bir günde toplam en fazla :minutes dakika video yükleyebilirsiniz. Yarın tekrar deneyin.', ['minutes' => intdiv($dailySeconds, 60)]));
        }
    }
}
