<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Enums\TranscodeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChannelDashboard\UploadRequest;
use App\Jobs\CancelTranscodingJobs;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Channel;
use App\Models\Video;
use Illuminate\Support\Facades\DB;

/**
 * Yükleme sayfası ve yüklenen videoların işleme durumu. Dosyanın kendisinin yüklenmesi
 * UploadSessionController'dadır.
 */
class UploadController extends Controller
{
    public function index(Channel $channel)
    {
        return inertia('ChannelDashboard/Upload', [
            'channel' => $channel->only('id', 'name'),
            'maxSizeMb' => UploadRequest::maxSizeMb(),
        ]);
    }

    /**
     * Kanalın hâlâ işlenmekte olan videoları. Sayfa yenilendiğinde yükleme paneli
     * takibe buradan devam eder.
     */
    public function active(Channel $channel)
    {
        return $channel->videos()
            ->whereHas('latestTranscode', fn ($query) => $query->whereIn('status', TranscodeStatus::open()))
            ->with('latestTranscode')
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (Video $video) => $video->only([
                'id', 'title', ...Video::TRANSCODE_ATTRIBUTES, 'playable_at', 'video_thumbnail',
            ]));
    }

    /**
     * Yükleme sayfası ve içerik listesi işleme durumunu buradan takip eder.
     */
    public function show(Video $video)
    {
        $video->loadMissing('latestTranscode');

        return $video->only(['id', ...Video::TRANSCODE_ATTRIBUTES, 'playable_at', 'video_thumbnail', 'duration']);
    }

    /**
     * Başarısız olan (ya da servise hiç ulaşamamış) bir videoyu tekrar gönderir.
     */
    public function retry(Video $video)
    {
        abort_if($video->transcode_status === TranscodeStatus::Ready, 409, 'Video zaten hazır.');
        abort_unless($video->raw_file_path, 409, 'Kaynak dosya artık yok; videoyu yeniden yükleyin.');

        // Süren deneme bırakılır (servisten gelecek geç bildirimleri yok sayılır), yeni deneme sıraya girer
        $sentToService = DB::transaction(function () use ($video) {
            // Yalnızca servise gönderilmiş denemeler serviste de durdurulur ("pending" hiç gitmedi)
            $sent = $video->transcodes()
                ->whereIn('status', [TranscodeStatus::Queued, TranscodeStatus::Processing])
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            $video->transcodes()
                ->whereIn('status', TranscodeStatus::open())
                ->update(['status' => TranscodeStatus::Canceled]);

            $video->transcodes()->create();

            return $sent;
        });

        // Eski iş serviste sürerse worker boşuna meşgul olur ve kanalın kuyruktaki sınırı aşılır
        if ($sentToService) {
            CancelTranscodingJobs::dispatch($sentToService);
        }

        SubmitVideoForTranscoding::dispatch($video->channel_id);

        return $this->show($video->fresh());
    }
}
