<?php

namespace Tests\Feature;

use App\Actions\Videos\DeleteVideo;
use App\Actions\Transcoding\ApplyTranscodingUpdate;
use App\Actions\Transcoding\HandleTranscoderEvent;
use App\Contracts\TranscoderEvents;
use App\Contracts\VideoTranscoder;
use App\Enums\TranscodeStatus;
use App\Exceptions\TranscoderUnavailableException;
use App\Jobs\CancelTranscodingJobs;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Channel;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoTranscode;
use App\Services\Transcoding\RedisStreamTranscoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Concerns\UploadsVideosInChunks;
use Tests\Fakes\FakeRedisClient;
use Tests\Fakes\FakeTranscoderEvents;
use Tests\TestCase;

class TranscodingTest extends TestCase
{
    use RefreshDatabase, UploadsVideosInChunks;

    // Dönüştürme denemesinin (iş) kimliği; geçmişe ait bir ULID, sonradan açılan denemeler ondan yenidir
    private const string JOB = '01h00000000000000000000001';

    private FakeTranscoderEvents $events;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.transcoder.url' => 'http://transcoder.test',
            'services.transcoder.token' => 'api-token-api-token-api-token-1234',
        ]);
        Storage::fake('local');

        $this->events = new FakeTranscoderEvents;
        $this->app->instance(TranscoderEvents::class, $this->events);
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    /** Serviste işlenmekte olan video; dönüştürme denemesinin id'si servisteki iş kimliğidir */
    private function processingVideo(array $attributes = [], TranscodeStatus $status = TranscodeStatus::Processing, string $jobId = self::JOB): Video
    {
        Storage::disk('uploads')->put('raw-video-files/kaynak.mp4', 'ham');

        $video = Video::factory()->unpublished()->create([
            'raw_file_path' => 'raw-video-files/kaynak.mp4',
            'playable_at' => null,
            'thumbnail' => null,
            ...$attributes,
        ]);

        $video->transcodes()->create(['id' => $jobId, 'status' => $status, 'progress' => 10]);

        // Servis hazırlıkta küçük resmi işin klasörüne yazar (video diskinde)
        $this->videosDisk()->put($video->hlsDirectory($jobId).'/thumbnail.jpg', 'jpg');

        return $video;
    }

    private function videosDisk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('filesystems.videos_disk'));
    }

    /** Servisin ürettiği küçük resmin medya diskindeki (herkese açık) kopyası */
    private function generatedThumbnail(Video $video, string $jobId = self::JOB): string
    {
        return $video->mediaDirectory()."/thumbnails/generated-{$jobId}.jpg";
    }

    /**
     * Servisin yaptığı gibi olay kuyruğuna bir olay yazar ve dinleyiciyi (transcoder:listen)
     * bekleyen olayları işleyecek şekilde çalıştırır. Olayın kimliğini döner.
     */
    private function event(string $event, string $jobId, string $videoId, array $payload = []): string
    {
        $id = $this->events->add($event, $jobId, $videoId, $payload);

        $this->artisan('transcoder:listen', ['--once' => true])->assertSuccessful();

        return $id;
    }

    /** Kuyruğa yazılanları kaydeden, istenirse "Redis kapalı" gibi davranan sahte servis */
    private function fakeTranscoder(bool $unavailable = false): object
    {
        $fake = new class($unavailable) implements VideoTranscoder
        {
            public array $submitted = [];

            /** Servisin durum sorgusuna vereceği cevap */
            public string $status = 'queued';

            public function __construct(public bool $unavailable) {}

            public function submit(Video $video, string $jobId): void
            {
                if ($this->unavailable) {
                    throw new TranscoderUnavailableException('İş kuyruğuna (Redis) ulaşılamadı. Redis çalışıyor mu?');
                }

                // Gönderim anında deneme "queued" olarak zaten kaydedilmiş olmalı
                $this->submitted[] = ['video' => $video->id, 'job' => $jobId, 'saved_status' => VideoTranscode::find($jobId)?->status];
            }

            public function status(string $jobId): array
            {
                return ['status' => $this->status, 'progress' => 0, 'error' => null, 'result' => null];
            }

            /** @var list<string> serviste iptal edilen iş kimlikleri */
            public array $canceled = [];

            public function cancel(string $jobId): void
            {
                if ($this->unavailable) {
                    throw new TranscoderUnavailableException('Dönüştürme servisine ulaşılamadı.');
                }

                $this->canceled[] = $jobId;
            }
        };

        $this->app->instance(VideoTranscoder::class, $fake);

        return $fake;
    }

    public function test_upload_submits_video_after_response_with_job_id_saved_first(): void
    {
        $fake = $this->fakeTranscoder();
        $owner = $this->owner();

        $content = $this->mp4Bytes();
        $this->uploadVideo($owner, 'tatil.mp4', $content)->assertCreated();

        $video = Video::firstWhere('title', 'tatil');
        $this->assertSame(TranscodeStatus::Queued, $video->transcode_status);

        // Ham video servisin okuyabileceği depolamaya aktarılır, sunucuda kopyası kalmaz
        $this->assertSame($content, Storage::disk('uploads')->get($video->raw_file_path));
        Storage::disk('local')->assertMissing($video->raw_file_path);
        $this->assertSame($video->id, $fake->submitted[0]['video']);
        $this->assertSame($video->latestTranscode->id, $fake->submitted[0]['job']);
        $this->assertSame(TranscodeStatus::Queued, $fake->submitted[0]['saved_status']);
    }

    public function test_unreachable_queue_keeps_video_waiting_and_sync_submits_it(): void
    {
        $fake = $this->fakeTranscoder(unavailable: true);
        $owner = $this->owner();

        $this->uploadVideo($owner, 'deneme.mp4')->assertCreated();

        // Kuyruğa ulaşamamak videonun hatası değil: başarısız olmaz, sırada bekler
        $video = Video::firstWhere('title', 'deneme');
        $this->assertSame(TranscodeStatus::Pending, $video->transcode_status);
        $this->assertNull($video->transcode_error);
        $jobId = $video->latestTranscode->id;

        // Kuyruk geri geldi; zamanlanmış senkronizasyon aynı denemeyi gönderir (kullanıcı bir şey yapmaz)
        $fake->unavailable = false;
        $this->artisan('videos:sync-transcoding')->assertSuccessful();

        $video->refresh();
        $this->assertSame(TranscodeStatus::Queued, $video->transcode_status);
        $this->assertSame($jobId, $video->latestTranscode->id);
        $this->assertSame(1, $video->transcodes()->count());
        $this->assertSame([$video->id], array_column($fake->submitted, 'video'));
    }

    public function test_retry_cancels_the_open_attempt_and_ignores_its_late_events(): void
    {
        $fake = $this->fakeTranscoder();
        $owner = $this->owner();
        $video = $this->processingVideo(['channel_id' => $owner->channel->id]);

        $this->actingAs($owner)
            ->postJson(route('channel-dashboard.video.transcode.retry', $video))
            ->assertOk()
            ->assertJsonPath('transcode_status', 'queued');

        $this->assertSame(TranscodeStatus::Canceled, VideoTranscode::find(self::JOB)->status);
        // Serviste de durdurulur; yeni deneme iptal edilmez
        $this->assertSame([self::JOB], $fake->canceled);

        // İptal edilen işten geç gelen bildirim yeni denemeyi bozmaz
        $this->event('job.failed', self::JOB, $video->id, ['error' => 'geç']);
        $this->assertSame(TranscodeStatus::Queued, $video->fresh()->transcode_status);
    }

    private function redisTranscoder(FakeRedisClient $client): RedisStreamTranscoder
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('client')->andReturn($client);

        return new RedisStreamTranscoder($connection, 'transcode:jobs', 'http://transcoder.test', 'token');
    }

    public function test_redis_transcoder_writes_unprefixed_stream_entry(): void
    {
        $video = $this->processingVideo();
        $client = new FakeRedisClient(replies: [
            // Gerçek Redis'in XRANGE yanıtı biçiminde: [[kimlik, [alan, değer, ...]], ...]
            'XRANGE' => [['1700000000000-0', ['job_id', 'job-99', 'external_id', $video->id]]],
        ]);
        $transcoder = $this->redisTranscoder($client);

        $transcoder->submit($video, 'job-99');

        $this->assertSame([
            'XADD', 'transcode:jobs', 'MAXLEN', '~', '10000', '*',
            'job_id', 'job-99',
            'external_id', $video->id,
            'input', 'raw-video-files/kaynak.mp4',
            'output_dir', $video->hlsDirectory('job-99'),
            'max_duration', '900',
            'max_source_height', '2160',
        ], $client->commands[0]);

        // Depolama %85'i geçince en yüksek kalite de sınırlanır
        config(['video.storage.capacity_gb' => 1]);
        $video->update(['storage_bytes' => (int) (0.9 * 1024 ** 3)]);
        Cache::flush();
        $transcoder->submit($video, 'job-100');
        $this->assertSame(['max_rendition', '720'], array_slice($client->commands[1], -2));

        // Servis işi henüz almadıysa (404) ama iş kuyruktaysa hâlâ sırada sayılır
        Http::fake(['transcoder.test/jobs/*' => Http::response(['message' => 'yok'], 404)]);
        $this->assertSame('queued', $transcoder->status('job-99')['status']);
    }

    public function test_redis_transcoder_reports_a_job_missing_from_the_queue_as_lost(): void
    {
        $transcoder = $this->redisTranscoder(new FakeRedisClient(replies: [
            'XRANGE' => [['1700000000000-0', ['job_id', 'baska-is', 'external_id', 'v1']]],
        ]));

        Http::fake(['transcoder.test/jobs/*' => Http::response(['message' => 'yok'], 404)]);

        $this->assertSame('lost', $transcoder->status('job-99')['status']);
    }

    public function test_redis_error_reply_is_not_mistaken_for_a_queued_job(): void
    {
        // Predis hata yanıtını fırlatmaz (ör. bellek dolu); yakalanmazsa iş kuyruğa yazılmış sanılırdı
        $transcoder = $this->redisTranscoder(new FakeRedisClient(errors: [
            'XADD' => 'OOM command not allowed when used memory > \'maxmemory\'.',
        ]));

        $this->expectException(TranscoderUnavailableException::class);
        $this->expectExceptionMessage('OOM');

        $transcoder->submit($this->processingVideo(), self::JOB);
    }

    public function test_redis_error_reply_keeps_the_attempt_waiting_for_the_next_sync(): void
    {
        $channel = $this->owner()->channel;
        $video = $this->pendingVideo($channel, 'ilk');
        $this->app->instance(VideoTranscoder::class, $this->redisTranscoder(new FakeRedisClient(errors: [
            'XADD' => 'READONLY You can\'t write against a read only replica.',
        ])));

        SubmitVideoForTranscoding::dispatch($channel->id);

        // Hata yanıtı sessizce "sırada" sayılmaz, ama deneme de yakılmaz: gönderilmemiş olarak bekler
        $this->assertSame(TranscodeStatus::Pending, $this->statusOf($video));
    }

    public function test_sync_resubmits_a_job_that_was_lost_from_the_queue(): void
    {
        $fake = $this->fakeTranscoder();
        $fake->status = 'lost';
        $video = $this->processingVideo(status: TranscodeStatus::Queued);
        VideoTranscode::whereKey(self::JOB)->toBase()->update(['updated_at' => now()->subMinutes(10)]);

        $this->artisan('videos:sync-transcoding')->assertSuccessful();

        // Aynı deneme sıraya geri alındı ve yeniden gönderildi; kanalın sırası açıldı
        $this->assertSame([self::JOB], array_column($fake->submitted, 'job'));
        $this->assertSame(TranscodeStatus::Queued, $this->statusOf($video));
    }

    public function test_sync_does_not_resubmit_a_job_that_was_just_queued(): void
    {
        $fake = $this->fakeTranscoder();
        $fake->status = 'lost';
        $video = $this->processingVideo(status: TranscodeStatus::Queued);

        $this->artisan('videos:sync-transcoding')->assertSuccessful();

        $this->assertSame([], $fake->submitted);
        $this->assertSame(TranscodeStatus::Queued, $this->statusOf($video));
    }

    public function test_redis_transcoder_reports_unavailable_queue(): void
    {
        $client = Mockery::mock();
        $client->shouldReceive('executeRaw')->andThrow(new \RuntimeException('Connection refused'));
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('client')->andReturn($client);

        $this->expectException(TranscoderUnavailableException::class);

        (new RedisStreamTranscoder($connection, 'transcode:jobs', 'http://transcoder.test', 'token'))
            ->submit($this->processingVideo(), self::JOB);
    }

    public function test_retry_is_only_for_owner(): void
    {
        $video = $this->processingVideo(status: TranscodeStatus::Failed);

        $this->actingAs($this->owner())
            ->postJson(route('channel-dashboard.video.transcode.retry', $video))
            ->assertForbidden();
    }

    public function test_events_are_acknowledged_once_applied(): void
    {
        $video = $this->processingVideo();

        $id = $this->event('job.progress', self::JOB, $video->id, ['progress' => 50]);

        $this->assertSame(50, $video->fresh()->processing_percentage);
        $this->assertSame([$id], $this->events->acked);
        $this->assertSame([], $this->events->pending);
    }

    public function test_event_that_fails_is_retried_later_instead_of_lost(): void
    {
        $video = $this->processingVideo();

        // İlk denemede veritabanı o an yazılamıyormuş gibi
        $handler = Mockery::mock(HandleTranscoderEvent::class);
        $handler->shouldReceive('__invoke')->once()->andThrow(new \RuntimeException('Veritabanı bağlantısı yok'));
        $this->app->instance(HandleTranscoderEvent::class, $handler);

        $id = $this->event('job.progress', self::JOB, $video->id, ['progress' => 50]);

        $this->assertSame([], $this->events->acked);
        $this->assertArrayHasKey($id, $this->events->pending);

        // Sorun geçti: bekleyen olay yeniden alınıp işlenir
        $this->app->forgetInstance(HandleTranscoderEvent::class);
        $this->artisan('transcoder:listen', ['--once' => true])->assertSuccessful();

        $this->assertSame(50, $video->fresh()->processing_percentage);
        $this->assertSame([$id], $this->events->acked);
    }

    public function test_malformed_events_are_skipped_and_do_not_block_the_queue(): void
    {
        $video = $this->processingVideo();

        $this->events->addRaw(['event' => 'job.progress', 'job_id' => self::JOB, 'external_id' => $video->id, 'payload' => 'json değil']);
        $this->events->addRaw(['event' => 'bilinmeyen.olay', 'job_id' => self::JOB, 'external_id' => $video->id, 'payload' => '{}']);
        $this->event('job.completed', self::JOB, $video->id, ['result' => []]);   // oynatma listesi yok
        $this->event('job.progress', self::JOB, $video->id, ['progress' => 30]);

        $this->assertSame(30, $video->fresh()->processing_percentage);
        $this->assertSame(TranscodeStatus::Processing, $video->fresh()->transcode_status);
        $this->assertCount(4, $this->events->acked);
    }

    public function test_progress_never_goes_backwards_and_stays_below_100(): void
    {
        $video = $this->processingVideo();

        $this->event('job.progress', self::JOB, $video->id, ['progress' => 60]);
        $this->event('job.progress', self::JOB, $video->id, ['progress' => 40]);
        $this->assertSame(60, $video->fresh()->processing_percentage);

        $this->event('job.progress', self::JOB, $video->id, ['progress' => 100]);
        $this->assertSame(99, $video->fresh()->processing_percentage);
    }

    public function test_completed_makes_video_playable_and_removes_raw_file(): void
    {
        $video = $this->processingVideo();

        $this->event('job.completed', self::JOB, $video->id, [
            'progress' => 100,
            'result' => [
                'playlist' => $video->hlsDirectory(self::JOB).'/master.m3u8',
                'thumbnail' => $video->hlsDirectory(self::JOB).'/thumbnail.jpg',
                'duration' => 42,
                'storage_bytes' => 123456789,
            ],
        ]);

        $video->refresh();
        $this->assertSame(TranscodeStatus::Ready, $video->transcode_status);
        // Depolama doluluğu bu boyutlardan hesaplanır (StoragePressure)
        $this->assertSame(123456789, (int) $video->storage_bytes);
        $this->assertSame(100, $video->processing_percentage);
        $this->assertSame(42, (int) $video->duration);
        $this->assertSame(route('video.media', [$video->id, 'hls/'.self::JOB.'/master.m3u8']), $video->video_url);
        // Küçük resim herkese açık medya diskine kopyalanır (HLS klasörü herkese açık değil)
        $this->assertSame($this->generatedThumbnail($video), $video->thumbnail);
        Storage::disk('media')->assertExists($this->generatedThumbnail($video));
        $this->assertNotNull($video->playable_at);
        $this->assertNull($video->raw_file_path);
        Storage::disk('uploads')->assertMissing('raw-video-files/kaynak.mp4');

        // Tamamlanan videoya geç gelen bir "başarısız" olayı durumu bozmaz
        $this->event('job.failed', self::JOB, $video->id, ['error' => 'geç']);
        $this->assertSame(TranscodeStatus::Ready, $video->fresh()->transcode_status);
    }

    /** Servisin bir kalite bitince gönderdiği ara sonuç */
    private function partialResult(Video $video, array $renditions): array
    {
        return [
            'playlist' => $video->hlsDirectory(self::JOB).'/master.m3u8',
            'thumbnail' => $video->hlsDirectory(self::JOB).'/thumbnail.jpg',
            'duration' => 42,
            'renditions' => array_map(fn ($name) => ['name' => $name], $renditions),
        ];
    }

    public function test_first_ready_rendition_makes_video_watchable_while_others_are_processed(): void
    {
        $video = $this->processingVideo(['is_published' => true]);
        $this->assertFalse($video->isPublic());

        $this->event('job.rendition_ready', self::JOB, $video->id, [
            'progress' => 20,
            'rendition' => '360p',
            'result' => $this->partialResult($video, ['360p']),
        ]);

        $video->refresh();
        $this->assertSame(TranscodeStatus::Processing, $video->transcode_status);
        $this->assertSame(20, $video->processing_percentage);
        $this->assertNotNull($video->playable_at);
        $this->assertTrue($video->isPublic());
        $this->assertTrue(Video::published()->whereKey($video->id)->exists());
        $this->assertStringEndsWith('/hls/'.self::JOB.'/master.m3u8', $video->video_url);
        $this->assertSame($this->generatedThumbnail($video), $video->thumbnail);
        $this->assertSame(42, (int) $video->duration);
        // İşleme sürüyor: ham dosya henüz silinmez (diğer kaliteler ondan üretiliyor)
        $this->assertSame('raw-video-files/kaynak.mp4', $video->raw_file_path);
        Storage::disk('uploads')->assertExists('raw-video-files/kaynak.mp4');

        // Sonraki kaliteler izlenebilir olma anını değiştirmez
        $playableAt = $video->playable_at;
        $this->travel(5)->minutes();
        $this->event('job.rendition_ready', self::JOB, $video->id, [
            'progress' => 50,
            'rendition' => '720p',
            'result' => $this->partialResult($video, ['360p', '720p']),
        ]);
        $this->assertEquals($playableAt, $video->fresh()->playable_at);
        $this->assertSame(50, $video->fresh()->processing_percentage);

        $this->event('job.completed', self::JOB, $video->id, ['result' => $this->partialResult($video, ['360p', '720p', '1080p'])]);

        $video->refresh();
        $this->assertSame(TranscodeStatus::Ready, $video->transcode_status);
        $this->assertSame(100, $video->processing_percentage);
        $this->assertEquals($playableAt, $video->playable_at);
        $this->assertNull($video->raw_file_path);
    }

    public function test_rendition_ready_without_playlist_is_skipped(): void
    {
        $video = $this->processingVideo();

        $this->event('job.rendition_ready', self::JOB, $video->id, ['progress' => 30, 'result' => []]);

        $this->assertNull($video->fresh()->playable_at);
        $this->assertSame(10, $video->fresh()->processing_percentage);
    }

    public function test_completion_removes_outputs_of_earlier_attempts(): void
    {
        $video = $this->processingVideo();
        $videos = $this->videosDisk();
        $media = Storage::disk('media');
        $videos->put($video->hlsDirectory('onceki-deneme').'/360p/segment_0000.ts', 'eski');
        $videos->put($video->hlsDirectory(self::JOB).'/360p/segment_0000.ts', 'yeni');
        $videos->put($video->hlsDirectory(self::JOB).'/master.m3u8', '#EXTM3U');
        $media->put($video->mediaDirectory().'/thumbnails/kapak.jpg', 'kapak');

        $this->event('job.completed', self::JOB, $video->id, ['result' => $this->partialResult($video, ['360p'])]);

        $this->assertSame([$video->hlsDirectory(self::JOB)], $videos->directories($video->mediaDirectory().'/hls'));
        $videos->assertExists($video->hlsDirectory(self::JOB).'/360p/segment_0000.ts');
        // HLS dışındaki dosyalara dokunulmaz
        $media->assertExists($video->mediaDirectory().'/thumbnails/kapak.jpg');
    }

    public function test_output_of_a_job_sent_before_versioned_directories_is_kept(): void
    {
        $video = $this->processingVideo();
        $videos = $this->videosDisk();
        // Eski biçim: çıktı doğrudan hls/ altında
        $videos->put($video->mediaDirectory().'/hls/360p/segment_0000.ts', 'ts');

        $this->event('job.completed', self::JOB, $video->id, ['result' => [
            'playlist' => $video->mediaDirectory().'/hls/master.m3u8',
            'thumbnail' => $video->mediaDirectory().'/hls/thumbnail.jpg',
            'duration' => 5,
        ]]);

        $this->assertSame(TranscodeStatus::Ready, $video->fresh()->transcode_status);
        $videos->assertExists($video->mediaDirectory().'/hls/360p/segment_0000.ts');
    }

    public function test_sync_command_makes_partially_processed_video_watchable(): void
    {
        $video = $this->processingVideo();
        Http::fake(['transcoder.test/jobs/'.self::JOB => Http::response([
            'id' => self::JOB, 'status' => 'processing', 'progress' => 35, 'error' => null,
            'result' => $this->partialResult($video, ['360p']),
        ])]);

        $this->artisan('videos:sync-transcoding')->assertSuccessful();

        $video->refresh();
        $this->assertSame(TranscodeStatus::Processing, $video->transcode_status);
        $this->assertNotNull($video->playable_at);
        $this->assertSame(35, $video->processing_percentage);
    }

    public function test_thumbnail_of_an_earlier_attempt_is_replaced_and_its_copy_removed(): void
    {
        $video = $this->processingVideo();
        $media = Storage::disk('media');
        // Önceki deneme oynatılabilir hale gelip kendi küçük resmini kopyalamıştı
        $earlier = $this->generatedThumbnail($video, 'onceki-deneme');
        $media->put($earlier, 'eski');
        $video->update(['thumbnail' => $earlier]);

        $this->event('job.completed', self::JOB, $video->id, ['result' => $this->partialResult($video, ['360p'])]);

        $this->assertSame($this->generatedThumbnail($video), $video->fresh()->thumbnail);
        $media->assertExists($this->generatedThumbnail($video));
        $media->assertMissing($earlier);
    }

    public function test_thumbnail_in_the_old_public_hls_folder_is_replaced(): void
    {
        $video = $this->processingVideo();
        // Eski düzen: küçük resim HLS klasöründeydi (medya diskinde)
        $video->update(['thumbnail' => $video->hlsDirectory('onceki-deneme').'/thumbnail.jpg']);

        $this->event('job.completed', self::JOB, $video->id, ['result' => $this->partialResult($video, ['360p'])]);

        $this->assertSame($this->generatedThumbnail($video), $video->fresh()->thumbnail);
    }

    public function test_thumbnail_is_copied_on_a_later_event_if_the_first_copy_failed(): void
    {
        $video = $this->processingVideo();
        // Servisin küçük resmi henüz okunamıyor (depolama o an kapalı gibi)
        $this->videosDisk()->delete($video->hlsDirectory(self::JOB).'/thumbnail.jpg');

        $this->event('job.rendition_ready', self::JOB, $video->id, ['progress' => 20, 'rendition' => '360p', 'result' => $this->partialResult($video, ['360p'])]);
        $this->assertNull($video->fresh()->thumbnail);
        $this->assertNotNull($video->fresh()->playable_at);

        $this->videosDisk()->put($video->hlsDirectory(self::JOB).'/thumbnail.jpg', 'jpg');
        $this->event('job.completed', self::JOB, $video->id, ['result' => $this->partialResult($video, ['360p'])]);

        $this->assertSame($this->generatedThumbnail($video), $video->fresh()->thumbnail);
    }

    public function test_late_queued_state_does_not_move_a_started_attempt_back(): void
    {
        $video = $this->processingVideo();

        app(ApplyTranscodingUpdate::class)($video, self::JOB, 'queued');
        $this->assertSame(TranscodeStatus::Processing, VideoTranscode::find(self::JOB)->status);

        $waiting = $this->processingVideo(status: TranscodeStatus::Pending, jobId: '01h00000000000000000000002');
        app(ApplyTranscodingUpdate::class)($waiting, '01h00000000000000000000002', 'queued');
        $this->assertSame(TranscodeStatus::Queued, VideoTranscode::find('01h00000000000000000000002')->status);
    }

    public function test_custom_thumbnail_is_kept_and_stale_jobs_are_ignored(): void
    {
        $video = $this->processingVideo(['thumbnail' => 'ozel/kapak.jpg']);

        $this->event('job.failed', 'eski-is', $video->id, ['error' => 'x']);
        $this->assertSame(TranscodeStatus::Processing, $video->fresh()->transcode_status);

        $this->event('job.completed', self::JOB, $video->id, ['result' => $this->partialResult($video, ['360p'])]);
        $this->assertSame('ozel/kapak.jpg', $video->fresh()->thumbnail);
    }

    public function test_output_outside_the_videos_folder_is_rejected(): void
    {
        $video = $this->processingVideo();
        $other = $this->processingVideo(jobId: '01h00000000000000000000003');

        // Başka videonun çıktısı ve klasör dışına çıkan yol
        $this->event('job.rendition_ready', self::JOB, $video->id, ['progress' => 40, 'result' => [
            'playlist' => $other->hlsDirectory('01h00000000000000000000003').'/master.m3u8',
        ]]);
        $this->assertNull($video->fresh()->playable_at);

        $this->event('job.completed', self::JOB, $video->id, ['result' => [
            'playlist' => $video->mediaDirectory().'/hls/../../../x/master.m3u8',
        ]]);

        $video->refresh();
        $this->assertSame(TranscodeStatus::Failed, $video->transcode_status);
        $this->assertNull($video->processed_file_path);
        $this->assertNotNull($video->raw_file_path);
    }

    public function test_completed_event_without_playlist_fails_the_attempt(): void
    {
        $video = $this->processingVideo();

        // Olay dinleyicisi böyle olayları zaten atlar; senkronizasyon komutu ise doğrudan uygular
        app(ApplyTranscodingUpdate::class)($video, self::JOB, 'completed', 100, null);

        $video->refresh();
        $this->assertSame(TranscodeStatus::Failed, $video->transcode_status);
        $this->assertNotNull($video->raw_file_path);
    }

    public function test_failed_event_stores_error(): void
    {
        $video = $this->processingVideo();

        $this->event('job.failed', self::JOB, $video->id, ['error' => 'Desteklenmeyen biçim']);

        $this->assertSame(TranscodeStatus::Failed, $video->fresh()->transcode_status);
        $this->assertSame('Desteklenmeyen biçim', $video->fresh()->transcode_error);
    }

    public function test_events_of_deleted_videos_are_acknowledged_and_skipped(): void
    {
        $id = $this->event('job.completed', 'x', 'silinmis', ['result' => ['playlist' => 'a']]);

        $this->assertSame([$id], $this->events->acked);
    }

    public function test_sync_command_applies_service_state(): void
    {
        $video = $this->processingVideo();
        Http::fake(['transcoder.test/jobs/'.self::JOB => Http::response([
            'id' => self::JOB, 'status' => 'completed', 'progress' => 100, 'error' => null,
            'result' => ['playlist' => $video->hlsDirectory(self::JOB).'/master.m3u8', 'thumbnail' => null, 'duration' => 9],
        ])]);

        $this->artisan('videos:sync-transcoding')->assertSuccessful();

        $this->assertSame(TranscodeStatus::Ready, $video->fresh()->transcode_status);
    }

    /** Yüklemesi bitmiş, servise henüz gönderilmemiş video */
    private function pendingVideo(Channel $channel, string $title, int $minutesAgo = 0): Video
    {
        $video = Video::factory()->unpublished()->create([
            'channel_id' => $channel->id,
            'title' => $title,
            'raw_file_path' => "raw-video-files/{$title}.mp4",
            'playable_at' => null,
            'created_at' => now()->subMinutes($minutesAgo),
        ]);

        $video->transcodes()->create(['created_at' => now()->subMinutes($minutesAgo)]);

        return $video;
    }

    private function statusOf(Video $video): TranscodeStatus
    {
        return $video->fresh()->transcode_status;
    }

    public function test_channel_has_at_most_one_video_in_the_service_queue(): void
    {
        $fake = $this->fakeTranscoder();
        $owner = $this->owner();

        $this->uploadVideo($owner, 'bir.mp4')->assertCreated();
        $this->uploadVideo($owner, 'iki.mp4')->assertCreated();
        $this->uploadVideo($owner, 'uc.mp4')->assertCreated();

        $this->assertSame(TranscodeStatus::Queued, Video::firstWhere('title', 'bir')->transcode_status);
        $this->assertSame(TranscodeStatus::Pending, Video::firstWhere('title', 'iki')->transcode_status);
        $this->assertSame(TranscodeStatus::Pending, Video::firstWhere('title', 'uc')->transcode_status);
        $this->assertCount(1, $fake->submitted);

        // Başka bir kanalın videosu bu kanalın sırasını beklemez
        $this->uploadVideo($this->owner(), 'baska.mp4')->assertCreated();

        $this->assertSame(TranscodeStatus::Queued, Video::firstWhere('title', 'baska')->transcode_status);
        $this->assertCount(2, $fake->submitted);
    }

    public function test_finished_video_frees_the_slot_for_the_oldest_waiting_one(): void
    {
        $fake = $this->fakeTranscoder();
        $channel = $this->owner()->channel;

        $first = $this->processingVideo(['channel_id' => $channel->id]);
        $newer = $this->pendingVideo($channel, 'yeni', minutesAgo: 1);
        $older = $this->pendingVideo($channel, 'eski', minutesAgo: 5);

        $this->event('job.completed', self::JOB, $first->id, [
            'result' => ['playlist' => $first->hlsDirectory(self::JOB).'/master.m3u8', 'thumbnail' => null, 'duration' => 5],
        ]);

        $this->assertSame(TranscodeStatus::Queued, $this->statusOf($older));
        $this->assertSame(TranscodeStatus::Pending, $this->statusOf($newer));
        $this->assertSame([$older->id], array_column($fake->submitted, 'video'));

        // Başarısız olan da yer açar
        $this->event('job.failed', $older->fresh()->latestTranscode->id, $older->id, ['error' => 'bozuk dosya']);

        $this->assertSame(TranscodeStatus::Queued, $this->statusOf($newer));
    }

    public function test_deleting_a_video_in_progress_frees_the_slot(): void
    {
        $fake = $this->fakeTranscoder();
        $channel = $this->owner()->channel;

        $processing = $this->processingVideo(['channel_id' => $channel->id]);
        $waiting = $this->pendingVideo($channel, 'bekleyen');

        app(DeleteVideo::class)($processing);

        $this->assertSame(TranscodeStatus::Queued, $this->statusOf($waiting));
        $this->assertCount(1, $fake->submitted);
    }

    public function test_deleting_a_video_in_progress_cancels_its_job_in_the_service(): void
    {
        $fake = $this->fakeTranscoder();
        $video = $this->processingVideo();

        app(DeleteVideo::class)($video);

        $this->assertModelMissing($video);
        $this->assertSame([self::JOB], $fake->canceled);
    }

    public function test_deleting_a_video_queues_the_cancel_and_a_late_cleanup_of_its_media(): void
    {
        Queue::fake();
        $video = $this->processingVideo();

        app(DeleteVideo::class)($video);

        // Silme, servise ulaşılmasını beklemez; iptal kuyrukta (gerekirse tekrar tekrar) denenir
        $this->assertModelMissing($video);
        Queue::assertPushed(CancelTranscodingJobs::class, 2);
        Queue::assertPushed(CancelTranscodingJobs::class, fn ($job) => $job->jobIds === [self::JOB]
            && $job->cleanupDirectory === $video->mediaDirectory() && $job->delay === null);
        Queue::assertPushed(CancelTranscodingJobs::class, fn ($job) => $job->jobIds === []
            && $job->cleanupDirectory === $video->mediaDirectory() && $job->delay !== null);
    }

    public function test_deleting_a_video_that_was_never_sent_does_not_call_the_service(): void
    {
        $fake = $this->fakeTranscoder();
        $video = $this->processingVideo(status: TranscodeStatus::Pending);

        app(DeleteVideo::class)($video);

        $this->assertSame([], $fake->canceled);
    }

    public function test_cancel_job_removes_output_written_before_the_cancel_arrived(): void
    {
        $fake = $this->fakeTranscoder();
        $videos = $this->videosDisk();
        $video = $this->processingVideo();
        // Servis, iptal ulaşana kadar silinen videonun klasörüne yazmaya devam etmiş
        $videos->put($video->hlsDirectory(self::JOB).'/master.m3u8', '#EXTM3U');
        $videos->put($video->hlsDirectory(self::JOB).'/360p/segment_0000.ts', 'geç');

        (new CancelTranscodingJobs([self::JOB], $video->mediaDirectory()))->handle($fake);

        $this->assertSame([self::JOB], $fake->canceled);
        $this->assertSame([], $videos->allFiles($video->mediaDirectory()));
    }

    public function test_cancel_job_is_retried_when_the_service_is_unreachable(): void
    {
        $fake = $this->fakeTranscoder(unavailable: true);

        $this->expectException(TranscoderUnavailableException::class);

        (new CancelTranscodingJobs([self::JOB]))->handle($fake);
    }

    public function test_redis_transcoder_cancels_over_http_and_treats_finished_jobs_as_done(): void
    {
        Http::fake([
            'transcoder.test/jobs/biten' => Http::response(['message' => 'İş zaten bitmiş'], 409),
            'transcoder.test/jobs/*' => Http::response(['status' => 'canceled']),
        ]);
        $transcoder = $this->redisTranscoder(new FakeRedisClient);

        $transcoder->cancel(self::JOB);
        $transcoder->cancel('biten');

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && $request->url() === 'http://transcoder.test/jobs/'.self::JOB
            && $request->hasHeader('Authorization', 'Bearer token'));
    }

    public function test_redis_transcoder_cancel_reports_server_errors_as_unavailable(): void
    {
        Http::fake(['transcoder.test/*' => Http::response('', 503)]);

        $this->expectException(TranscoderUnavailableException::class);

        $this->redisTranscoder(new FakeRedisClient)->cancel(self::JOB);
    }

    public function test_per_channel_limit_is_configurable(): void
    {
        config(['services.transcoder.per_channel_limit' => 2]);
        $fake = $this->fakeTranscoder();
        $channel = $this->owner()->channel;

        $videos = collect(range(1, 3))->map(fn ($i) => $this->pendingVideo($channel, "video-{$i}", minutesAgo: 10 - $i));

        SubmitVideoForTranscoding::dispatch($channel->id);

        $this->assertSame(
            [TranscodeStatus::Queued, TranscodeStatus::Queued, TranscodeStatus::Pending],
            $videos->map(fn ($video) => $this->statusOf($video))->all(),
        );
        $this->assertCount(2, $fake->submitted);
    }

    public function test_unreachable_queue_leaves_the_rest_waiting_and_sync_retries(): void
    {
        $fake = $this->fakeTranscoder(unavailable: true);
        $channel = $this->owner()->channel;

        $first = $this->pendingVideo($channel, 'ilk', minutesAgo: 2);
        $second = $this->pendingVideo($channel, 'ikinci', minutesAgo: 1);

        SubmitVideoForTranscoding::dispatch($channel->id);

        $this->assertSame(TranscodeStatus::Pending, $this->statusOf($first));
        $this->assertSame(TranscodeStatus::Pending, $this->statusOf($second));

        // Kuyruk geri geldi; zamanlanmış senkronizasyon sırayı kaldığı yerden yürütür: önce en eskisi
        $fake->unavailable = false;
        $this->artisan('videos:sync-transcoding')->assertSuccessful();

        $this->assertSame(TranscodeStatus::Queued, $this->statusOf($first));
        $this->assertSame(TranscodeStatus::Pending, $this->statusOf($second));
        $this->assertSame([$first->id], array_column($fake->submitted, 'video'));
    }

    /** "Bitti" olayının sonucu */
    /**
     * Senkronizasyon komutu videoları baştan yükler; bu arada dinleyici ya da kullanıcı videoyu
     * değiştirmiş olabilir. Güncelleme kilidin içinde videonun güncel haline uygulanır.
     */
    public function test_update_with_a_stale_video_model_uses_the_current_row(): void
    {
        $video = $this->processingVideo();
        $stale = Video::find($video->id);

        // Komut videoyu yükledikten sonra kullanıcı kendi küçük resmini yükledi
        Video::whereKey($video->id)->toBase()->update(['thumbnail' => 'ozel/kapak.jpg']);

        app(ApplyTranscodingUpdate::class)($stale, self::JOB, 'processing', 50, [
            'playlist' => $video->hlsDirectory(self::JOB).'/master.m3u8',
            'thumbnail' => $video->hlsDirectory(self::JOB).'/thumbnail.jpg',
        ]);

        $this->assertSame('ozel/kapak.jpg', $video->fresh()->thumbnail);
        $this->assertNotNull($video->fresh()->playable_at);
    }

    /** Dinleyici bitirdikten sonra servisten daha önce okunmuş "işleniyor" durumu uygulanmaz */
    public function test_late_processing_state_does_not_undo_completion(): void
    {
        $video = $this->processingVideo();
        $stale = Video::find($video->id);

        $this->event('job.completed', self::JOB, $video->id, $this->completedPayload($video));
        app(ApplyTranscodingUpdate::class)($stale, self::JOB, 'processing', 40);

        $video->refresh();
        $this->assertSame(TranscodeStatus::Ready, $video->transcode_status);
        $this->assertSame(100, $video->processing_percentage);
        $this->assertNull($video->raw_file_path);
    }

    private function completedPayload(Video $video): array
    {
        return [
            'progress' => 100,
            'result' => [
                'playlist' => $video->hlsDirectory(self::JOB).'/master.m3u8',
                'thumbnail' => $video->hlsDirectory(self::JOB).'/thumbnail.jpg',
                'duration' => 42,
            ],
        ];
    }

    public function test_completion_is_applied_again_if_the_video_could_not_be_saved(): void
    {
        $video = $this->processingVideo();

        // Video güncellemesi yalnızca ilk denemede hata verir (ör. kısa bir veritabanı kesintisi)
        $fail = true;
        Video::updating(function () use (&$fail) {
            if ($fail) {
                $fail = false;

                throw new \RuntimeException('veritabanı kapalı');
            }
        });

        $id = $this->event('job.completed', self::JOB, $video->id, $this->completedPayload($video));

        // Olay onaylanmadı ve deneme "hazır" kalmadı: yeniden teslim edilince işlenebilir
        $this->assertArrayHasKey($id, $this->events->pending);
        $this->assertSame(TranscodeStatus::Processing, $video->fresh()->transcode_status);
        $this->assertNull($video->fresh()->playable_at);

        // Olay yeniden teslim edildi
        $this->artisan('transcoder:listen', ['--once' => true])->assertSuccessful();

        $video->refresh();
        $this->assertSame([$id], $this->events->acked);
        $this->assertSame(TranscodeStatus::Ready, $video->transcode_status);
        $this->assertNotNull($video->playable_at);
        $this->assertStringEndsWith('/hls/'.self::JOB.'/master.m3u8', $video->video_url);
        $this->assertNull($video->raw_file_path);
    }

    public function test_subscribers_are_notified_when_completion_makes_a_published_video_public(): void
    {
        // Sahibi yayınlamış ama hiçbir kalitesi henüz hazır değil
        $video = $this->processingVideo(['is_published' => true]);
        $subscriber = User::factory()->create();
        Subscription::factory()->create(['user_id' => $subscriber->id, 'channel_id' => $video->channel_id]);

        // Bitince izlenebilir olur; bildirim işi dönüştürme sonucu kaydedildikten sonra gönderilir
        $this->event('job.completed', self::JOB, $video->id, $this->completedPayload($video));

        $this->assertTrue($video->fresh()->isPublic());
        $this->assertSame('new_video', $subscriber->notifications()->sole()->type);
    }

    public function test_internal_fields_are_hidden_from_clients(): void
    {
        $video = $this->processingVideo()->load('latestTranscode');

        $this->assertArrayNotHasKey('raw_file_path', $video->toArray());
        $this->assertArrayNotHasKey('latest_transcode', $video->toArray());
    }

    public function test_active_uploads_lists_only_unfinished_videos_of_the_channel(): void
    {
        $owner = $this->owner();
        $channel = $owner->channel;

        $processing = $this->processingVideo(['channel_id' => $channel->id]);
        $this->processingVideo(['channel_id' => $channel->id], TranscodeStatus::Ready, '01h00000000000000000000002');
        $this->processingVideo(['channel_id' => $channel->id], TranscodeStatus::Failed, '01h00000000000000000000003');
        $this->processingVideo(jobId: '01h00000000000000000000004'); // başka kanal

        $this->actingAs($owner)
            ->getJson(route('channel-dashboard.video.upload.active', ['channel' => $channel->id]))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $processing->id)
            ->assertJsonPath('0.transcode_status', 'processing');

        // Başka birinin kanalı görülemez
        $this->actingAs(User::factory()->create())
            ->getJson(route('channel-dashboard.video.upload.active', ['channel' => $channel->id]))
            ->assertForbidden();
    }
}
