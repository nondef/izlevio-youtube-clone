<?php

namespace Tests\Feature;

use App\Actions\Videos\DeleteVideo;
use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Jobs\SubmitVideoForTranscoding;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\UploadsVideosInChunks;
use Tests\TestCase;

class ChannelDashboardTest extends TestCase
{
    use RefreshDatabase, UploadsVideosInChunks;

    private function owner(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    public function test_owner_can_open_every_studio_page(): void
    {
        $owner = $this->owner();
        $channel = $owner->channel;
        $video = Video::factory()->for($channel)->create();

        $this->actingAs($owner);

        $this->get(route('channel-dashboard.index', $channel))->assertOk()
            ->assertInertia(fn ($page) => $page->component('ChannelDashboard/Home')->has('series', 28));
        $this->get(route('channel-dashboard.videos.index', $channel))->assertOk();
        $this->get(route('channel-dashboard.settings.index', $channel))->assertOk();
        $this->get(route('channel-dashboard.subscriptions.index', $channel))->assertOk();
        $this->get(route('channel-dashboard.video.upload.index', $channel))->assertOk();
        $this->get(route('channel-dashboard.videos.edit', $video))->assertOk();
    }

    public function test_other_users_cannot_access_someone_elses_studio(): void
    {
        $channel = $this->owner()->channel;
        $video = Video::factory()->for($channel)->create(['title' => 'Orijinal']);

        $this->actingAs($this->owner());

        $this->get(route('channel-dashboard.index', $channel))->assertForbidden();
        $this->get(route('channel-dashboard.settings.index', $channel))->assertForbidden();
        $this->put(route('channel-dashboard.settings.update', $channel), ['name' => 'Ele geçirildi', 'identifier' => 'hack'])
            ->assertForbidden();
        $this->put(route('channel-dashboard.videos.update', $video), ['title' => 'Ele geçirildi'])->assertForbidden();
        $this->patch(route('channel-dashboard.video.published', $video), ['is_published' => true])->assertForbidden();
        $this->delete(route('channel-dashboard.videos.destroy', $channel), ['ids' => [$video->id]])->assertForbidden();
        $this->get(route('channel-dashboard.video.upload.show', $video))->assertForbidden();
        $this->delete(route('channel-dashboard.channel-photo-delete', $channel))->assertForbidden();
        $this->put(route('channel-dashboard.avatar-color-change', $channel))->assertForbidden();

        $this->assertSame('Orijinal', $video->fresh()->title);
        $this->assertModelExists($video);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $channel = $this->owner()->channel;

        $this->get(route('channel-dashboard.index', $channel))->assertRedirect(route('login'));
    }

    public function test_owner_can_update_title_without_a_new_thumbnail(): void
    {
        $owner = $this->owner();
        $video = Video::factory()->for($owner->channel)->create();

        $this->actingAs($owner)
            ->put(route('channel-dashboard.videos.update', $video), ['title' => 'Yeni başlık', 'description' => null])
            ->assertRedirect();

        $this->assertSame('Yeni başlık', $video->fresh()->title);
    }

    public function test_bulk_delete_only_touches_own_videos_and_cleans_up_related_rows(): void
    {
        $owner = $this->owner();
        $mine = Video::factory()->for($owner->channel)->create();
        $theirs = Video::factory()->create();
        $mine->votes()->create(['user_id' => $owner->id, 'type' => 'up']);
        $owner->comments()->create(['video_id' => $mine->id, 'content' => 'Merhaba']);

        $this->actingAs($owner)
            ->delete(route('channel-dashboard.videos.destroy', $owner->channel), ['ids' => [$mine->id, $theirs->id]])
            ->assertRedirect();

        $this->assertModelMissing($mine);
        $this->assertModelExists($theirs);
        $this->assertDatabaseMissing('comments', ['video_id' => $mine->id]);
        $this->assertDatabaseMissing('votes', ['voteable_id' => $mine->id]);
    }

    public function test_video_files_are_deleted_only_when_the_deletion_is_committed(): void
    {
        $media = Storage::fake(config('filesystems.media_disk'));
        $videos = Storage::fake(config('filesystems.videos_disk'));
        $raw = Storage::fake(config('filesystems.raw_video_disk'));
        $video = Video::factory()->create(['raw_file_path' => 'raw-video-files/kaynak.mp4']);
        $videos->put($video->mediaDirectory().'/hls/is/master.m3u8', '#EXTM3U');
        $media->put($video->mediaDirectory().'/thumbnails/kapak.jpg', 'kapak');
        $raw->put('raw-video-files/kaynak.mp4', 'ham');

        // Silme bir transaction içinde (ör. hesap silme) ve sonraki bir adım hata veriyor
        try {
            DB::transaction(function () use ($video) {
                app(DeleteVideo::class)($video);

                throw new RuntimeException('sonraki adım başarısız');
            });
        } catch (RuntimeException) {
        }

        // Video kayıtta kaldı; dosyaları da yerinde
        $this->assertModelExists($video);
        $videos->assertExists($video->mediaDirectory().'/hls/is/master.m3u8');
        $media->assertExists($video->mediaDirectory().'/thumbnails/kapak.jpg');
        $raw->assertExists('raw-video-files/kaynak.mp4');

        // Geri alınan silme modeli "silinmiş" işaretli bırakır; kayıt yeniden okunur
        DB::transaction(fn () => app(DeleteVideo::class)(Video::findOrFail($video->id)));

        $this->assertModelMissing($video);
        $this->assertSame([], $media->allFiles($video->mediaDirectory()));
        $this->assertSame([], $videos->allFiles($video->mediaDirectory()));
        $raw->assertMissing('raw-video-files/kaynak.mp4');
    }

    public function test_visibility_toggle_returns_json(): void
    {
        $owner = $this->owner();
        $video = Video::factory()->for($owner->channel)->unpublished()->create();

        $this->actingAs($owner)
            ->patchJson(route('channel-dashboard.video.published', $video), ['is_published' => true])
            ->assertOk()
            ->assertJson(['is_published' => true]);
    }

    public function test_settings_accept_handle_with_or_without_at_sign(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)
            ->put(route('channel-dashboard.settings.update', $owner->channel), [
                'name' => 'Yeni Kanal',
                'identifier' => '@Yeni-Kanal',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('yeni-kanal', $owner->channel->fresh()->identifier);
    }

    public function test_upload_validates_file_type_and_submits_for_transcoding(): void
    {
        Storage::fake('local');
        Bus::fake();
        $owner = $this->owner();

        $this->startUpload($owner, 'virus.exe', 100)->assertUnprocessable()->assertJsonValidationErrors('file_name');

        $this->uploadVideo($owner, 'tatil-videom.mp4')
            ->assertCreated()
            ->assertJson(['video' => ['title' => 'tatil-videom', 'is_published' => false]]);

        Bus::assertDispatched(SubmitVideoForTranscoding::class, 1);
    }
}
