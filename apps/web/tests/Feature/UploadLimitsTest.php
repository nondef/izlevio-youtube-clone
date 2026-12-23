<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\UploadsVideosInChunks;
use Tests\TestCase;

/**
 * Yükleme oturumu açılmadan önceki sınırlar (UploadQuota), depolama doluluğu (StoragePressure) ve
 * depolama bakım komutları. Sınırlar config/video.php'den gelir.
 */
class UploadLimitsTest extends TestCase
{
    use RefreshDatabase, UploadsVideosInChunks;

    private const GB = 1024 ** 3;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('media');
        Storage::fake('videos');
        Bus::fake();
        Cache::flush();
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    private function video(User $owner, array $attributes = []): Video
    {
        return Video::factory()->for($owner->channel)->create($attributes);
    }

    public function test_daily_video_count_is_limited_and_only_counts_the_last_day(): void
    {
        config(['video.daily_videos' => 3]);
        $owner = $this->owner();
        $this->video($owner, ['duration' => 60, 'created_at' => now()->subHours(2)]);
        $this->video($owner, ['duration' => 60, 'created_at' => now()->subHours(2)]);
        // Dünden kalan video bugünkü sınıra sayılmaz
        $this->video($owner, ['duration' => 60, 'created_at' => now()->subDays(2)]);

        // Açık oturum da sayılır: aynı anda iki yükleme başlatıp sınırı aşmak olmaz
        $this->startUpload($owner, 'a.mp4', 100)->assertCreated();
        $this->startUpload($owner, 'b.mp4', 100)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Bir günde en fazla 3 video yükleyebilirsiniz. Yarın tekrar deneyin.');
    }

    public function test_daily_duration_is_limited(): void
    {
        config(['video.daily_minutes' => 30]);
        $owner = $this->owner();
        $this->video($owner, ['duration' => 30 * 60, 'created_at' => now()->subHour()]);

        $this->startUpload($owner, 'a.mp4', 100)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Bir günde toplam en fazla 30 dakika video yükleyebilirsiniz. Yarın tekrar deneyin.');
    }

    public function test_channel_quota_counts_every_video(): void
    {
        config(['video.channel_quota_minutes' => 60]);
        $owner = $this->owner();
        $this->video($owner, ['duration' => 59 * 60, 'created_at' => now()->subMonth()]);

        $this->startUpload($owner, 'a.mp4', 100)->assertCreated();

        $this->video($owner, ['duration' => 60, 'created_at' => now()->subMonth()]);
        VideoUpload::query()->delete();

        $this->startUpload($owner, 'b.mp4', 100)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Kanalınızın video kotası (toplam 1 saat) doldu. Yeni video yüklemek için eski videolarınızdan bazılarını silin.');
    }

    public function test_hourly_upload_sessions_are_rate_limited(): void
    {
        config(['video.hourly_upload_sessions' => 2, 'video.max_open_uploads' => 10]);
        $owner = $this->owner();

        $this->startUpload($owner, 'a.mp4', 100)->assertCreated();
        $this->startUpload($owner, 'b.mp4', 100)->assertCreated();
        $this->startUpload($owner, 'c.mp4', 100)->assertTooManyRequests();
    }

    public function test_storage_pressure_is_off_without_a_capacity(): void
    {
        config(['video.storage.capacity_gb' => null]);
        $owner = $this->owner();
        $this->video($owner, ['storage_bytes' => 500 * self::GB, 'duration' => 60, 'created_at' => now()->subMonth()]);

        $this->startUpload($owner, 'a.mp4', 100)->assertCreated();
    }

    public function test_uploads_close_when_storage_is_nearly_full(): void
    {
        config(['video.storage.capacity_gb' => 100]);
        $owner = $this->owner();
        $this->video($owner, ['storage_bytes' => 96 * self::GB, 'duration' => 60, 'created_at' => now()->subMonth()]);

        $this->startUpload($owner, 'a.mp4', 100)
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Şu an yeni video yüklenemiyor; depolama alanı dolmak üzere. Lütfen daha sonra tekrar deneyin.');
    }

    public function test_an_upload_needs_free_space_of_three_times_its_size(): void
    {
        config(['video.storage.capacity_gb' => 10, 'video.max_upload_mb' => 4096]);
        $owner = $this->owner();
        $this->video($owner, ['storage_bytes' => 4 * self::GB, 'duration' => 60, 'created_at' => now()->subMonth()]);

        // 6 GB boş: 2 GB'lık yükleme sığar, 2,5 GB'lık sığmaz
        $this->startUpload($owner, 'a.mp4', 2 * self::GB)->assertCreated();
        VideoUpload::query()->delete();
        Cache::flush();
        $this->startUpload($owner, 'b.mp4', (int) (2.5 * self::GB))->assertServiceUnavailable();
    }

    public function test_daily_limits_are_halved_when_storage_is_restricted(): void
    {
        config(['video.storage.capacity_gb' => 1000, 'video.daily_videos' => 4]);
        $owner = $this->owner();
        $this->video($owner, ['storage_bytes' => 860 * self::GB, 'duration' => 60, 'created_at' => now()->subMonth()]);
        $this->video($owner, ['duration' => 60, 'created_at' => now()->subHour()]);
        $this->video($owner, ['duration' => 60, 'created_at' => now()->subHour()]);

        $this->startUpload($owner, 'a.mp4', 100)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Bir günde en fazla 2 video yükleyebilirsiniz. Yarın tekrar deneyin.');
    }

    public function test_abandoned_uploads_are_pruned_sooner_when_storage_fills_up(): void
    {
        $owner = $this->owner();
        $upload = VideoUpload::create(['channel_id' => $owner->channel->id, 'file_name' => 'a.mp4', 'size' => 100]);
        VideoUpload::whereKey($upload->id)->update(['updated_at' => now()->subHours(8)]);

        $this->artisan('model:prune', ['--model' => [VideoUpload::class]]);
        $this->assertModelExists($upload);

        config(['video.storage.capacity_gb' => 1]);
        $this->video($owner, ['storage_bytes' => (int) (0.75 * self::GB)]);
        Cache::flush();

        $this->artisan('model:prune', ['--model' => [VideoUpload::class]]);
        $this->assertModelMissing($upload);
    }

    public function test_usage_command_reports_and_warns_over_the_threshold(): void
    {
        $owner = $this->owner();
        $this->video($owner, ['storage_bytes' => 8 * self::GB]);

        $this->artisan('storage:usage')
            ->expectsOutputToContain('Kapasite tanımlı değil')
            ->assertSuccessful();

        config(['video.storage.capacity_gb' => 10]);
        Log::spy();

        $this->artisan('storage:usage')->expectsOutputToContain('80.0% (warn)')->assertSuccessful();

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context['level'] === 'warn')->once();
    }

    public function test_transcoding_metrics_report_queue_depth_wait_and_failures(): void
    {
        $owner = $this->owner();
        $video = $this->video($owner);
        $video->transcodes()->create(['status' => 'queued', 'created_at' => now()->subMinutes(45)]);
        $video->transcodes()->create(['status' => 'pending']);
        $video->transcodes()->create(['status' => 'processing']);
        foreach (['ready', 'ready', 'ready', 'failed'] as $status) {
            $video->transcodes()->create(['status' => $status]);
        }
        // Bir günden eski sonuç orana katılmaz
        $video->transcodes()->create(['status' => 'failed', 'updated_at' => now()->subDays(2)]);

        Log::spy();
        $this->artisan('videos:transcoding-metrics')->assertSuccessful();

        Log::shouldHaveReceived('log')->with('warning', 'Dönüştürme kuyruğu', [
            'waiting' => 2,
            'processing' => 1,
            'oldest_wait_minutes' => 45,
            'finished_24h' => 4,
            'failed_24h' => 1,
            'failure_rate_24h' => 0.25,
        ])->once();
    }

    public function test_orphan_scan_only_reports_by_default_and_skips_recent_files(): void
    {
        $owner = $this->owner();
        $kept = $this->video($owner, ['raw_file_path' => 'raw-video-files/kept.mp4']);
        $deleted = $this->video($owner);
        $orphanDirectory = $deleted->mediaDirectory();
        $deleted->deleteQuietly();

        Storage::fake('uploads');
        Storage::disk('uploads')->put('raw-video-files/kept.mp4', 'x');
        Storage::disk('uploads')->put('raw-video-files/orphan.mp4', 'xx');
        Storage::disk('uploads')->put('raw-video-files/fresh.mp4', 'x');
        Storage::disk('local')->put('chunked-uploads/01oldsession0000000000000000.part', 'x');
        Storage::disk('videos')->put($kept->mediaDirectory().'/hls/job/master.m3u8', 'x');
        Storage::disk('videos')->put($orphanDirectory.'/hls/job/master.m3u8', 'x');
        Storage::disk('media')->put($orphanDirectory.'/thumbnails/a.jpg', 'x');

        $old = now()->subDays(2)->getTimestamp();
        foreach ([['uploads', 'raw-video-files/kept.mp4'], ['uploads', 'raw-video-files/orphan.mp4'], ['local', 'chunked-uploads/01oldsession0000000000000000.part'],
            ['videos', $kept->mediaDirectory().'/hls/job/master.m3u8'], ['videos', $orphanDirectory.'/hls/job/master.m3u8'], ['media', $orphanDirectory.'/thumbnails/a.jpg']] as [$disk, $path]) {
            touch(Storage::disk($disk)->path($path), $old);
        }

        Log::spy();
        $this->artisan('storage:orphans')->expectsOutputToContain('4 sahipsiz kayıt')->assertSuccessful();
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context['count'] === 4 && ! $context['deleted'])->once();
        Storage::disk('uploads')->assertExists('raw-video-files/orphan.mp4');

        $this->artisan('storage:orphans', ['--delete' => true])->assertSuccessful();

        Storage::disk('uploads')->assertMissing('raw-video-files/orphan.mp4');
        Storage::disk('local')->assertMissing('chunked-uploads/01oldsession0000000000000000.part');
        Storage::disk('videos')->assertMissing($orphanDirectory.'/hls/job/master.m3u8');
        Storage::disk('media')->assertMissing($orphanDirectory.'/thumbnails/a.jpg');
        // Bir kayda ait olan ve yeni (süren bir işe ait olabilecek) dosyalar kalır
        Storage::disk('uploads')->assertExists('raw-video-files/kept.mp4');
        Storage::disk('uploads')->assertExists('raw-video-files/fresh.mp4');
        Storage::disk('videos')->assertExists($kept->mediaDirectory().'/hls/job/master.m3u8');
    }
}
