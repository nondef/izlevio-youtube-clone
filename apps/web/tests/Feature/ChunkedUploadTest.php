<?php

namespace Tests\Feature;

use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UploadsVideosInChunks;
use Tests\TestCase;

/**
 * proxy yolu: depolama servisi olmadan (RAW_VIDEO_DISK=local) parçalar Laravel'e gelir.
 * Doğrudan depolamaya yükleme için bkz. DirectUploadTest.
 */
class ChunkedUploadTest extends TestCase
{
    use RefreshDatabase, UploadsVideosInChunks;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.raw_video_disk' => 'local']);
        Storage::fake('local');
        Bus::fake();
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    public function test_chunk_that_cannot_be_written_is_not_counted_and_can_be_resent(): void
    {
        $owner = $this->owner();
        $content = $this->mp4Bytes(2000);
        $id = $this->startUpload($owner, 'tatil.mp4', strlen($content))->assertCreated()->json('id');
        $partial = VideoUpload::find($id)->partialPath();
        $disk = Storage::disk('local');

        // Yarım dosyanın yerine yazılamayan bir şey (ör. disk dolu) koy
        $disk->delete($partial);
        $disk->makeDirectory($partial);

        $this->sendChunk($owner, $id, 0, substr($content, 0, 1000))
            ->assertStatus(507)
            ->assertJson(['offset' => 0]);
        $this->assertSame(0, VideoUpload::find($id)->received);

        // Yer açıldı: tarayıcı aynı parçayı aynı konumdan yeniden gönderir
        $disk->deleteDirectory($partial);
        $disk->put($partial, '');

        $this->sendChunk($owner, $id, 0, substr($content, 0, 1000))->assertOk()->assertJson(['offset' => 1000]);
        $this->sendChunk($owner, $id, 1000, substr($content, 1000))->assertCreated();

        $this->assertSame($content, $disk->get(Video::firstWhere('title', 'tatil')->raw_file_path));
    }

    public function test_upload_resumes_from_the_offset_the_server_reports(): void
    {
        $owner = $this->owner();
        $content = $this->mp4Bytes(2500);

        $id = $this->startUpload($owner, 'tatil.mp4', strlen($content))
            ->assertCreated()
            ->assertJsonStructure(['id', 'offset', 'chunk_size'])
            ->json('id');

        $this->sendChunk($owner, $id, 0, substr($content, 0, 1000))->assertOk()->assertJson(['offset' => 1000]);

        // Sayfa yenilendi: tarayıcı kaldığı yeri sorar
        $this->actingAs($owner)
            ->getJson(route('channel-dashboard.video.upload.session', $id))
            ->assertOk()
            ->assertJson(['offset' => 1000, 'size' => 2500]);

        // Yanlış konumdan gelen parça kabul edilmez, doğru konum döner
        $this->sendChunk($owner, $id, 0, substr($content, 0, 1000))->assertConflict()->assertJson(['offset' => 1000]);

        $this->sendChunk($owner, $id, 1000, substr($content, 1000, 1000))->assertOk();
        $this->sendChunk($owner, $id, 2000, substr($content, 2000))
            ->assertCreated()
            ->assertJsonPath('video.title', 'tatil');

        $video = Video::firstWhere('title', 'tatil');
        $this->assertSame($content, Storage::disk('local')->get($video->raw_file_path));
        $this->assertSame(0, VideoUpload::count());
        $this->assertSame([], Storage::disk('local')->files('chunked-uploads'));
        Bus::assertDispatched(SubmitVideoForTranscoding::class, 1);
    }

    public function test_content_that_is_not_mp4_is_rejected_when_upload_completes(): void
    {
        $owner = $this->owner();

        $this->uploadVideo($owner, 'sahte.mp4', 'MZ'.str_repeat('x', 1500))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Yalnızca MP4 videolar yüklenebilir.');

        $this->assertSame(0, Video::count());
        $this->assertSame(0, VideoUpload::count());
        Bus::assertNothingDispatched();
    }

    public function test_size_is_limited_and_chunks_cannot_overflow_it(): void
    {
        config(['video.max_upload_mb' => 1]);
        $owner = $this->owner();

        $this->startUpload($owner, 'buyuk.mp4', 2 * 1024 * 1024)->assertUnprocessable()->assertJsonValidationErrors('size');

        $id = $this->startUpload($owner, 'kucuk.mp4', 10)->json('id');
        $this->sendChunk($owner, $id, 0, str_repeat('x', 11))->assertUnprocessable();
    }

    public function test_only_the_uploader_can_touch_an_upload(): void
    {
        $owner = $this->owner();
        $stranger = $this->owner();
        $id = $this->startUpload($owner, 'tatil.mp4', 100)->json('id');

        $this->actingAs($stranger)->getJson(route('channel-dashboard.video.upload.session', $id))->assertForbidden();
        $this->sendChunk($stranger, $id, 0, 'x')->assertForbidden();
        $this->actingAs($stranger)->deleteJson(route('channel-dashboard.video.upload.cancel', $id))->assertForbidden();

        // Başkasının kanalına yükleme başlatılamaz
        $this->actingAs($stranger)
            ->postJson(route('channel-dashboard.video.upload.store', $owner->channel), ['file_name' => 'a.mp4', 'size' => 10])
            ->assertForbidden();
    }

    public function test_cancel_removes_the_partial_file(): void
    {
        $owner = $this->owner();
        $id = $this->startUpload($owner, 'tatil.mp4', 100)->json('id');
        $this->sendChunk($owner, $id, 0, str_repeat('x', 50));

        $this->actingAs($owner)->deleteJson(route('channel-dashboard.video.upload.cancel', $id))->assertNoContent();

        $this->assertSame(0, VideoUpload::count());
        $this->assertSame([], Storage::disk('local')->files('chunked-uploads'));
    }

    public function test_final_step_can_be_retried_when_the_video_could_not_be_created(): void
    {
        $owner = $this->owner();
        $content = $this->mp4Bytes(1000);
        $id = $this->startUpload($owner, 'tatil.mp4', strlen($content))->json('id');

        // Son parça ulaştı ama video kaydedilemedi (ör. veritabanı kesintisi)
        $this->mock(\App\Actions\Uploads\CreateVideoFromUpload::class)
            ->shouldReceive('__invoke')->once()->andThrow(new \RuntimeException('veritabanı yok'));
        $this->withoutExceptionHandling([\RuntimeException::class]);

        try {
            $this->sendChunk($owner, $id, 0, $content);
        } catch (\RuntimeException) {
        }

        $upload = VideoUpload::find($id);
        $this->assertSame(1000, $upload->received);
        Storage::disk('local')->assertExists($upload->proxyRawPath());

        // Tarayıcı dosyanın sonundan boş parçayla son adımı yeniden dener
        $this->app->forgetInstance(\App\Actions\Uploads\CreateVideoFromUpload::class);
        $this->app->offsetUnset(\App\Actions\Uploads\CreateVideoFromUpload::class);

        $this->sendChunk($owner, $id, 1000, '')->assertCreated()->assertJsonPath('video.title', 'tatil');

        $video = Video::firstWhere('title', 'tatil');
        $this->assertSame($upload->proxyRawPath(), $video->raw_file_path);
        $this->assertSame($content, Storage::disk('local')->get($video->raw_file_path));
        $this->assertSame(0, VideoUpload::count());
    }

    public function test_pruning_removes_a_completed_file_that_never_became_a_video(): void
    {
        $owner = $this->owner();
        $id = $this->startUpload($owner, 'eski.mp4', 100)->json('id');
        $upload = VideoUpload::find($id);
        Storage::disk('local')->put($upload->proxyRawPath(), 'ham');
        VideoUpload::whereKey($id)->update(['updated_at' => now()->subDays(2)]);

        Artisan::call('model:prune', ['--model' => [VideoUpload::class]]);

        Storage::disk('local')->assertMissing($upload->proxyRawPath());
    }

    public function test_stale_uploads_are_pruned_with_their_files(): void
    {
        $owner = $this->owner();
        $staleId = $this->startUpload($owner, 'eski.mp4', 100)->json('id');
        $freshId = $this->startUpload($owner, 'yeni.mp4', 100)->json('id');

        VideoUpload::whereKey($staleId)->update(['updated_at' => now()->subDays(2)]);

        Artisan::call('model:prune', ['--model' => [VideoUpload::class]]);

        $this->assertNull(VideoUpload::find($staleId));
        $this->assertNotNull(VideoUpload::find($freshId));
        Storage::disk('local')->assertMissing("chunked-uploads/{$staleId}.part");
        Storage::disk('local')->assertExists("chunked-uploads/{$freshId}.part");
    }

    public function test_open_upload_sessions_per_channel_are_limited(): void
    {
        config(['video.max_open_uploads' => 2]);
        $owner = $this->owner();

        $staleId = $this->startUpload($owner, 'a.mp4', 100)->assertCreated()->json('id');
        $this->startUpload($owner, 'b.mp4', 100)->assertCreated();
        $this->startUpload($owner, 'c.mp4', 100)->assertUnprocessable()->assertJsonValidationErrors('file');

        // Bir gündür ilerlemeyen oturum sayılmaz (zaten silinecek)
        VideoUpload::whereKey($staleId)->update(['updated_at' => now()->subDays(2)]);
        $this->startUpload($owner, 'c.mp4', 100)->assertCreated();
    }
}
