<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * HLS dosyaları anonim okunamayan video diskinde durur ve yalnızca Laravel üzerinden verilir:
 * gizlenen ya da yönetimce kaldırılan videonun adresi önceden bilinse de oynatılamaz.
 */
class VideoMediaAccessTest extends TestCase
{
    use RefreshDatabase;

    private const string JOB = '01h00000000000000000000001';

    private function videosDisk(): Filesystem
    {
        return Storage::disk(config('filesystems.videos_disk'));
    }

    /** Dönüştürülmüş video: oynatma listesi ve bir parça video diskinde */
    private function video(array $attributes = []): Video
    {
        $owner = User::factory()->create();
        $channel = Channel::factory()->for($owner)->create();

        $video = Video::factory()->for($channel)->create(['is_published' => true, ...$attributes]);
        $video->forceFill(['processed_file_path' => $video->hlsDirectory(self::JOB).'/master.m3u8'])->saveQuietly();

        $this->videosDisk()->put($video->hlsDirectory(self::JOB).'/master.m3u8', "#EXTM3U\n360p/index.m3u8\n");
        $this->videosDisk()->put($video->hlsDirectory(self::JOB).'/360p/segment_0000.ts', 'ts-bytes');

        return $video;
    }

    private function mediaUrl(Video $video, string $file): string
    {
        return route('video.media', [$video->id, 'hls/'.self::JOB.'/'.$file]);
    }

    public function test_video_url_points_to_the_access_checked_route_not_to_storage(): void
    {
        $video = $this->video();

        $this->assertSame($this->mediaUrl($video, 'master.m3u8'), $video->video_url);
    }

    public function test_guest_can_play_a_public_video(): void
    {
        $video = $this->video();

        $this->get($video->video_url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.apple.mpegurl')
            ->assertSee('360p/index.m3u8', false);

        $response = $this->get($this->mediaUrl($video, '360p/segment_0000.ts'))->assertOk();
        $this->assertSame('ts-bytes', $response->streamedContent());
    }

    public function test_hidden_video_is_not_served_to_others_but_owner_can_preview_it(): void
    {
        $video = $this->video();
        $playlist = $video->video_url;
        $segment = $this->mediaUrl($video, '360p/segment_0000.ts');

        // Adres video herkese açıkken alınmıştı; sonra sahibi videoyu gizledi
        $video->update(['is_published' => false]);

        $this->get($playlist)->assertNotFound();
        $this->get($segment)->assertNotFound();
        $this->actingAs(User::factory()->create())->get($playlist)->assertNotFound();

        $this->actingAs($video->channel->user)->get($playlist)->assertOk();
        $this->actingAs($video->channel->user)->get($segment)->assertOk();
    }

    public function test_video_removed_by_moderation_is_not_served(): void
    {
        $video = $this->video();
        $playlist = $video->video_url;

        // Yönetim paneli (ayrı uygulama) yalnızca blocked_at'i yazar
        Video::whereKey($video->id)->toBase()->update(['blocked_at' => now()]);

        $this->get($playlist)->assertNotFound();
        $this->get($this->mediaUrl($video, '360p/segment_0000.ts'))->assertNotFound();
    }

    public function test_missing_unknown_and_unsafe_paths_return_not_found(): void
    {
        $video = $this->video();

        $this->get($this->mediaUrl($video, 'yok.m3u8'))->assertNotFound();
        $this->get($this->mediaUrl($video, '360p/segment_9999.ts'))->assertNotFound();
        $this->get(route('video.media', ['01h0000000000000000000zzzz', 'hls/x/master.m3u8']))->assertNotFound();
        // Yalnızca HLS dosyaları; üst klasöre çıkış yok
        $this->get('/media/videos/'.$video->id.'/hls/'.self::JOB.'/thumbnail.jpg')->assertNotFound();
        $this->get('/media/videos/'.$video->id.'/hls/../../other/master.m3u8')->assertNotFound();
        $this->get('/media/videos/'.$video->id.'/hls/'.self::JOB.'//master.m3u8')->assertNotFound();
    }

    public function test_segments_on_object_storage_redirect_to_a_short_lived_signed_url(): void
    {
        $video = $this->video();

        // Gerçek S3 diski (imza yerelde hesaplanır; ağa çıkılmaz)
        config([
            'filesystems.videos_disk' => 'videos',
            'filesystems.disks.videos' => [
                'driver' => 's3',
                'key' => 'anahtar',
                'secret' => 'gizli',
                'region' => 'us-east-1',
                'endpoint' => 'http://storage:8333',
                'use_path_style_endpoint' => true,
                'bucket' => 'videos',
                'public_endpoint' => 'http://media.test:8088',
            ],
            'video.segment_url_ttl' => 120,
        ]);
        Storage::forgetDisk('videos');

        $response = $this->get($this->mediaUrl($video, '360p/segment_0000.ts'))->assertRedirect();
        $location = $response->headers->get('Location');

        // Tarayıcının ulaştığı adresle imzalanır, Docker içi adresle değil
        $this->assertStringStartsWith('http://media.test:8088/videos/'.$video->hlsDirectory(self::JOB).'/360p/segment_0000.ts?', $location);
        $this->assertStringContainsString('X-Amz-Signature=', $location);
        // SDK süreyi o anki saniyeye göre hesaplar; saniye sınırında 119 çıkabilir
        $this->assertMatchesRegularExpression('/X-Amz-Expires=1(19|20)(&|$)/', $location);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // Gizlenen videonun parçası için imzalı adres verilmez
        $video->update(['is_published' => false]);
        $this->get($this->mediaUrl($video, '360p/segment_0000.ts'))->assertNotFound();
    }

    public function test_move_command_moves_existing_hls_out_of_the_public_disk(): void
    {
        $owner = User::factory()->create();
        $video = Video::factory()->for(Channel::factory()->for($owner))->create([
            'thumbnail' => null,
        ]);
        $media = Storage::disk('media');
        $old = $video->hlsDirectory(self::JOB);
        $media->put("{$old}/master.m3u8", '#EXTM3U');
        $media->put("{$old}/360p/segment_0000.ts", 'ts');
        $media->put("{$old}/thumbnail.jpg", 'jpg');
        $media->put($video->mediaDirectory().'/thumbnails/kapak.jpg', 'kapak');
        $video->forceFill(['thumbnail' => "{$old}/thumbnail.jpg", 'processed_file_path' => "{$old}/master.m3u8"])->saveQuietly();
        $updatedAt = $video->fresh()->updated_at;

        $this->artisan('videos:move-hls-to-private-storage')->assertSuccessful();

        $this->videosDisk()->assertExists("{$old}/master.m3u8");
        $this->videosDisk()->assertExists("{$old}/360p/segment_0000.ts");
        $this->assertSame([], $media->allFiles($video->mediaDirectory().'/hls'));
        // Kullanıcının küçük resmine dokunulmaz; servisinki kalıcı yerine kopyalanır
        $media->assertExists($video->mediaDirectory().'/thumbnails/kapak.jpg');
        $generated = $video->mediaDirectory().'/thumbnails/generated-'.self::JOB.'.jpg';
        $media->assertExists($generated);
        $this->assertSame($generated, $video->fresh()->thumbnail);
        $this->assertEquals($updatedAt, $video->fresh()->updated_at);

        // Tekrar çalıştırmak güvenli
        $this->artisan('videos:move-hls-to-private-storage')->assertSuccessful();
        $this->videosDisk()->assertExists("{$old}/master.m3u8");
    }

    public function test_move_command_keeps_the_only_copy_when_writing_fails(): void
    {
        $video = Video::factory()->create(['thumbnail' => null]);
        $media = Storage::disk('media');
        $old = $video->hlsDirectory(self::JOB);
        $media->put("{$old}/master.m3u8", '#EXTM3U');

        // Yerel diskler hata fırlatmak yerine false döner (throw => false)
        $failing = \Mockery::mock(Filesystem::class);
        $failing->shouldReceive('writeStream')->andReturn(false);
        $failing->shouldNotReceive('deleteDirectory');
        Storage::set(config('filesystems.videos_disk'), $failing);

        $this->artisan('videos:move-hls-to-private-storage')->assertFailed();

        $media->assertExists("{$old}/master.m3u8");
    }
}
